import { readSeries, setAxis } from '../../../src/ts/tiff-axes';
import { readTiffFile } from '../../../src/ts/tiff-file';

describe('TIFF download limits', () => {
  it('accepts a file exactly at the limit', async () => {
    const file = await readTiffFile(new Response(Uint8Array.of(1, 2, 3)), 3);
    expect(Array.from(file)).to.deep.equal([1, 2, 3]);
  });

  it('cancels oversized streams with missing or incorrect lengths', async () => {
    for (const length of [null, '2', '8']) {
      let cancelled = false;
      const body = new ReadableStream({
        start(controller) {
          controller.enqueue(Uint8Array.of(1, 2));
          controller.enqueue(Uint8Array.of(3, 4));
        },
        cancel() { cancelled = true; },
      });
      const headers = new Headers();
      if (length) headers.set('Content-Length', length);
      const error = await readTiffFile(new Response(body, { headers }), 3).catch(reason => reason);
      expect(error).to.be.instanceOf(RangeError);
      expect(cancelled).to.equal(true);
    }
  });
});

describe('TIFF plane mapping', () => {
  it('keeps hidden axes valid when switching series', () => {
    const label = document.createElement('label');
    const input = document.createElement('input');
    input.type = 'number';
    input.min = '1';
    input.required = true;
    label.append(document.createElement('span'), input);
    for (const value of ['-1', '0.5', '', '3']) {
      input.value = value;
      setAxis(input, 1);
      expect(label.hidden).to.equal(true);
      expect(input.valueAsNumber).to.equal(1);
      expect(input.checkValidity()).to.equal(true);
    }
    input.value = '2';
    setAxis(input, 3);
    expect(label.hidden).to.equal(false);
    expect(input.valueAsNumber).to.equal(2);
  });

  const shape = { width: 10, height: 20, components: 1 };
  const series = (ifd: number) => `<Image Name="Field ${ifd}">
    <Pixels SizeX="10" SizeY="20" SizeC="5" SizeT="2" SizeZ="3" DimensionOrder="XYZCT">
      <Channel Name="Nuclei" Color="-16776961"/><Channel/><Channel/><Channel/><Channel/>
      <TiffData IFD="${ifd}" PlaneCount="30"/>
    </Pixels>
  </Image>`;

  it('respects position, time and depth when Z varies faster than channels', () => {
    const description = `<OME>${series(30)}${series(0)}</OME>`;
    const fields = readSeries({ ...shape, pages: 60, description });
    expect(fields[0].planes(1, 2)).to.deep.equal([47, 50, 53, 56, 59]);
    expect(fields[1].planes(0, 0)).to.deep.equal([0, 3, 6, 9, 12]);
    expect(fields[1].channels[0]).to.deep.equal({ name: 'Nuclei', color: 0xff0000 });
  });

  it('keeps packed RGB in one plane and respects explicit time offsets', () => {
    const description = `<OME><Image>
      <Pixels SizeX="10" SizeY="20" SizeC="3" SizeT="2" SizeZ="1" DimensionOrder="XYCZT">
        <Channel SamplesPerPixel="3"/>
        <TiffData IFD="0" FirstT="1"/><TiffData IFD="1" FirstT="0"/>
      </Pixels></Image></OME>`;
    const [field] = readSeries({ ...shape, components: 3, pages: 2, description });
    expect(field.planes(0, 0)).to.deep.equal([1]);
    expect(field.planes(1, 0)).to.deep.equal([0]);
  });

  it('supports ImageJ channels, slices and frames', () => {
    const description = 'ImageJ=1.54\nchannels=5\nslices=3\nframes=2';
    const [field] = readSeries({ ...shape, pages: 30, description });
    expect(field.planes(1, 1)).to.deep.equal([20, 21, 22, 23, 24]);
  });

  it('falls back to page browsing for missing or overlapping planes', () => {
    for (const description of [`<OME>${series(0)}</OME>`, `<OME>${series(0)}${series(29)}</OME>`]) {
      expect(readSeries({ ...shape, pages: 60, description })).to.deep.equal([]);
    }
  });
});

describe('TIFF attachments', () => {
  it('shows 16-bit pages with a common intensity window in both layouts', () => {
    // Two 2×2 little-endian grayscale pages with values 0, 1000, ... 7000.
    const stack = Cypress.Buffer.from('SUkqAAgAAAAJAAABAwABAAAAAgAAAAEBAwABAAAAAgAAAAIBAwABAAAAEAAAAAMBAwABAAAAAQAAAAYBAwABAAAAAQAAABEBBAABAAAAegAAABUBAwABAAAAAQAAABYBAwABAAAAAgAAABcBAwABAAAACAAAAIIAAAAAAOgD0Ae4CwkAAAEDAAEAAAACAAAAAQEDAAEAAAACAAAAAgEDAAEAAAAQAAAAAwEDAAEAAAABAAAABgEDAAEAAAABAAAAEQEEAAEAAAD0AAAAFQEDAAEAAAABAAAAFgEDAAEAAAACAAAAFwEDAAEAAAAIAAAAAAAAAKAPiBNwF1gb', 'base64');
    cy.login();
    cy.request('PATCH', '/api/v2/users/me', { uploads_layout: 1 });
    cy.request('POST', '/api/v2/experiments', { title: 'TIFF preview' })
      .then(response => cy.extractIdFromLocation(response))
      .then(id => cy.visit(`/experiments.php?mode=edit&id=${id}`));
    cy.get('#elabftw-dropzone.dz-clickable').selectFile({
      contents: stack, fileName: 'stack.TIFF', mimeType: 'image/tiff',
    }, { action: 'drag-drop' });

    const checkPixel = (expected: number) => {
      cy.get<HTMLCanvasElement>('[data-cy="tiff-canvas"]').should('be.visible').should(canvas => {
        expect(canvas[0].getContext('2d').getImageData(1, 0, 1, 1).data[0]).to.eq(expected);
      });
    };
    cy.get('[data-cy="tiff-viewer"]').should('not.exist');
    cy.contains('[data-cy="upload-grid-item"] [data-upload-filename]', 'stack.TIFF').click();
    cy.get('[data-cy="tiff-channels"]').should('not.be.visible');
    checkPixel(36);
    cy.get('[data-cy="tiff-viewer"] [name=page]').clear().type('2').blur();
    checkPixel(182);
    cy.get('[data-cy="tiff-viewer"] [name=high]').clear().type('5000').blur();
    checkPixel(255);
    cy.get('[data-cy="tiff-reset"]').click();
    checkPixel(182);
    cy.get<HTMLCanvasElement>('[data-cy="tiff-histogram"]').should('be.visible').then($plot => {
      const plot = $plot[0];
      const win = plot.ownerDocument.defaultView as Window & typeof globalThis;
      const { left, width } = plot.getBoundingClientRect();
      cy.stub(plot, 'setPointerCapture');
      const send = (type: string, x: number) => plot.dispatchEvent(new win.PointerEvent(type, {
        pointerId: 1, clientX: left + width * x,
      }));
      send('pointerdown', 0);
      send('pointermove', 0.25);
      send('pointerup', 0.25);
      send('pointerdown', 1);
      send('pointermove', 0.75);
      send('pointerup', 0.75);
    });
    cy.get('[data-cy="tiff-viewer"] [name=low]').should('have.value', '1750');
    cy.get('[data-cy="tiff-viewer"] [name=high]').should('have.value', '5250');
    checkPixel(237);
    cy.get('[data-cy="tiff-reset"]').click();
    checkPixel(182);
    cy.get('#uploadGridModal .btn-close').click();
    cy.get('[data-cy="tiff-viewer"]').should('not.exist');
    cy.get('[data-action="toggle-uploads-layout"]').click();
    const toggle = '[data-action="toggle-upload-details"]';
    cy.get(toggle).click();
    checkPixel(36);
    cy.get(toggle).click();
    cy.get('[data-cy="tiff-viewer"]').should('not.exist');
    cy.get(toggle).click();
    checkPixel(36);
    cy.get(toggle).click();
  });

  it('masks RGB channels independently and keeps the original sample values', () => {
    // All four pixels have the same RGB value (40, 80, 120).
    const rgb = Cypress.Buffer.from('SUkqAAgAAAAOAAABBAABAAAAAgAAAAEBBAABAAAAAgAAAAIBAwADAAAAtgAAAAMBAwABAAAAAQAAAAYBAwABAAAAAgAAABEBBAABAAAA4AAAABUBAwABAAAAAwAAABYBBAABAAAAAgAAABcBBAABAAAADAAAABoBBQABAAAAvAAAABsBBQABAAAAxAAAABwBAwABAAAAAQAAACgBAwABAAAAAQAAADEBAgAMAAAAzAAAAAAAAAAIAAgACAABAAAAAQAAAAEAAAABAAAAdGlmZmZpbGUucHkAAAAAAAAAAAAoUHgoUHgoUHgoUHg=', 'base64');
    cy.login();
    cy.request('PATCH', '/api/v2/users/me', { uploads_layout: 1 });
    cy.request('POST', '/api/v2/experiments', { title: 'TIFF channels' })
      .then(response => cy.extractIdFromLocation(response))
      .then(id => cy.visit(`/experiments.php?mode=edit&id=${id}`));
    cy.get('#elabftw-dropzone.dz-clickable').selectFile({
      contents: rgb, fileName: 'color.tif', mimeType: 'image/tiff',
    }, { action: 'drag-drop' });
    cy.contains('[data-cy="upload-grid-item"] [data-upload-filename]', 'color.tif').click();
    const checkColor = (expected: number[]) => {
      cy.get<HTMLCanvasElement>('[data-cy="tiff-canvas"]').should('be.visible').should(canvas => {
        expect(Array.from(canvas[0].getContext('2d').getImageData(0, 0, 1, 1).data)).to.deep.eq([...expected, 255]);
      });
    };
    checkColor([40, 80, 120]);
    cy.get('[data-cy="tiff-viewer"] [name=green]').uncheck();
    checkColor([40, 0, 120]);
    cy.get('[data-cy="tiff-viewer"] [name=blue]').uncheck();
    checkColor([40, 0, 0]);
    cy.get('[data-cy="tiff-canvas"]').trigger('pointermove', { eventConstructor: 'PointerEvent' });
    cy.get('[data-cy="tiff-viewer"] [data-pixel]').should('contain.text', '[40, 80, 120]');
    cy.get('[data-cy="tiff-viewer"] [name=red]').uncheck();
    checkColor([0, 0, 0]);
    cy.get('[data-cy="tiff-channels"] input').check();
    checkColor([40, 80, 120]);
    cy.get('#uploadGridModal .btn-close').click();
  });
});
