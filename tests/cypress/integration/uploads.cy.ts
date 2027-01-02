type SortableWindow = Window & typeof globalThis & {
  $(element: HTMLElement): {sortable(method: 'option', option: 'update'): () => void};
};

describe('Uploads', () => {
  const toolbar = '[data-cy="upload-selection-toolbar"]';
  const grid = '[data-cy="ungrouped-upload-grid"]';
  const groupBody = (id: number | 'default') => `[data-cy="upload-group-body-${id}"]`;
  let experimentId: number | undefined;

  beforeEach(() => {
    experimentId = undefined;
    cy.login();
    cy.request('PATCH', '/api/v2/users/me', {uploads_layout: 1});
    cy.request('POST', '/api/v2/experiments', {title: 'Cypress uploads'})
      .then(response => cy.extractIdFromLocation(response))
      .then(id => {
        experimentId = id;
        for (const name of ['first.json', 'second.json']) {
          cy.request('POST', `/api/v2/experiments/${id}/uploads`, {
            action: 'createfromstring', file_type: 'json', real_name: name, content: '{}',
          });
        }
        cy.visit(`/experiments.php?mode=edit&id=${id}`);
      });
  });

  afterEach(() => {
    if (experimentId) cy.request('DELETE', `/api/v2/experiments/${experimentId}`);
  });

  function createGroup(title: string) {
    cy.get('[data-toggle-target="addUploadGroupForm"]').click();
    cy.get('#addUploadGroupForm input[name="title"]').type(title);
    cy.get('[data-action="create-upload-group"]').click();
    return cy.contains('[data-upload-drop-group] strong', title)
      .invoke('attr', 'data-groupid').should('match', /^\d+$/).then(id => Number(id));
  }

  // The sortable moves nodes before the PATCH. Wait for the server-rendered
  // fragment so the assertions cannot pass on our own temporary DOM changes.
  function saveOrder(container: HTMLElement, alias: '@files' | '@groups') {
    const win = container.ownerDocument.defaultView as SortableWindow;
    win.$(container).sortable('option', 'update').call(container);
    cy.wait(alias).then(({request, response}) => {
      expect(response?.statusCode).to.eq(200);
      if (alias === '@files') {
        const payload = typeof request.body === 'string' ? JSON.parse(request.body) : request.body;
        const groups: {upload_ids: number[]}[] = payload.grouped_ordering;
        const ids = groups.flatMap(group => group.upload_ids);
        expect(ids).to.have.length(2);
        expect(new Set(ids).size).to.eq(2);
      }
    });
    cy.document().should(doc => {
      expect(doc.contains(container), 'original sortable replaced').to.eq(false);
    });
  }

  function moveBoth(groupId: number | 'default') {
    cy.contains(`${toolbar} button`, 'Move to').click();
    cy.get(`[data-action="move-upload-selection"][data-groupid="${groupId === 'default' ? '' : groupId}"]`).click();
    // Query the destination and its files together on every retry, including after reloadUploads().
    cy.get(`${groupBody(groupId)} [data-upload-item]`).should('have.length', 2);
  }

  it('uploads and duplicates a file in a group, then keeps the files when the group is deleted', () => {
    createGroup('Raw data').then(id => {
      const body = groupBody(id);
      const header = `[data-upload-drop-group="${id}"]`;
      cy.get(`${body} input[type="file"]`).selectFile('tests/_data/example.png', {force: true});
      cy.get(`${body} [data-upload-item]`).should('contain.text', 'example.png');
      cy.get(`${body} [data-bs-toggle="dropdown"]`).click();
      cy.get(`${body} [data-action="duplicate-upload"]`).should('be.visible').click();
      cy.get(`${body} [data-upload-item]`).should('have.length', 2);

      cy.get(`${header} strong`).click();
      cy.get(`${header} input[type="text"]`).clear().type('Contracts');
      cy.contains(`${header} button`, 'Save').click();
      cy.get(`${header} strong`).should('have.text', 'Contracts');

      cy.get(`${header} [data-action="destroy-upload-group"]`).click();
      cy.get(body).should('not.exist');
      cy.get('[data-cy="upload-grid-item"]').should('have.length', 4);
    });
  });

  it('persists file and group ordering without saving the drag helper', () => {
    cy.intercept('PATCH', `**/api/v2/experiments/${experimentId}/uploads`).as('files');
    cy.intercept('PATCH', `**/api/v2/experiments/${experimentId}/upload_groups`).as('groups');
    createGroup('Processed');
    createGroup('Raw data').then(id => {
      const body = groupBody(id);
      cy.get(`${body} .uploads-sortable`).then($target => {
        const target = $target[0];
        const files = Array.from(target.ownerDocument.querySelectorAll<HTMLElement>(`${grid} [data-upload-item]`));
        expect(files).to.have.length(2);
        const helper = files[0].cloneNode(true) as HTMLElement;
        helper.classList.add('ui-sortable-helper');
        target.append(files[0], helper);
        saveOrder(target, '@files');
      });
      cy.get(`${body} [data-upload-item]`).should('have.length', 1);
      cy.get(`${grid} [data-upload-item]`).should('have.length', 1);

      cy.get('.upload-groups-sortable').then($groups => {
        const last = $groups[0].lastElementChild as HTMLElement;
        $groups[0].prepend(last);
        saveOrder($groups[0], '@groups');
        cy.get('.upload-groups-sortable > [data-groupid]').first().should('have.attr', 'data-groupid', last.dataset.groupid);
      });
      cy.get(`[data-action="destroy-upload-group"][data-id="${id}"]`).click();
      cy.get(`${grid} [data-upload-item]`).should('have.length', 2);
    });
  });

  it('moves a rectangle selection into a collapsed group and back from the table', () => {
    createGroup('Results').then(id => {
      const toggle = `[data-cy="toggle-upload-group-${id}"]`;
      cy.get(toggle).click();
      cy.get(groupBody(id)).should('not.be.visible');
      cy.get(grid).scrollIntoView().then($grid => {
        const element = $grid[0];
        const win = element.ownerDocument.defaultView as Window & typeof globalThis;
        const rect = element.getBoundingClientRect();
        // Synthetic events have no native pointer to capture. Cover the whole grid in either file order.
        cy.stub(element, 'setPointerCapture');
        function send(type: string, clientX: number, clientY: number) {
          element.dispatchEvent(new win.PointerEvent(type, {
            bubbles: true, pointerType: 'mouse', pointerId: 1, clientX, clientY,
          }));
        }
        send('pointerdown', rect.left + 1, rect.top + 1);
        send('pointermove', rect.right - 1, rect.bottom - 1);
        send('pointerup', rect.right - 1, rect.bottom - 1);
      });
      cy.get(toolbar).should('contain.text', '2 files selected');
      moveBoth(id);
      cy.get(groupBody(id)).should('not.be.visible');
      cy.get(groupBody('default')).should('not.exist');

      cy.get('[data-action="toggle-uploads-layout"]').click();
      cy.get(`${groupBody(id)} tr[data-upload-item]`).should('have.length', 2);
      cy.get(toggle).click();
      cy.get(`${groupBody(id)} [data-upload-checkbox]`).check();
      moveBoth('default');
      cy.get(`${groupBody(id)} [data-upload-item]`).should('not.exist');
    });
  });

  it('opens a PDF in a separate tab and keeps the filename for details', () => {
    cy.get('#elabftw-dropzone.dz-clickable').selectFile('tests/_data/digicert.pdf', { action: 'drag-drop' });
    cy.contains('[data-upload-filename]', 'digicert.pdf').closest('[data-upload-item]').as('pdf');
    cy.get('@pdf').find('a[download]').then($download => {
      cy.get('@pdf').find('[data-cy="view-pdf"]').should($view => {
        expect($view.prop('href')).to.equal($download.prop('href'));
        expect($view).to.have.attr('target', '_blank');
        expect($view).to.have.attr('rel', 'noopener');
        expect($view).not.to.have.attr('download');
      });
    });
    cy.get('@pdf').find('[data-upload-filename]').click();
    cy.get('#uploadGridModalTitle').should('be.visible').and('have.text', 'digicert.pdf');
    cy.get('#uploadGridModal .btn-close').click();
  });

  it('opens the same preview and details from the card, filename, View and comment', () => {
    cy.contains('[data-upload-filename]', 'first.json').closest('[data-upload-item]').as('card');
    cy.get('@card').find('[data-upload-checkbox]').check();
    cy.get('#uploadGridModal').should('not.be.visible');
    cy.get('@card').find('[data-upload-checkbox]').uncheck();
    cy.get('@card').find('.upload-tile-name').should('not.have.attr', 'href');
    cy.get('@card').find('.upload-tile-actions a[download="first.json"]').then($link => {
      cy.get('@card').find('.upload-tile-name').click();
      cy.get('#uploadGridModalBody p > [data-upload-download]:first-child').should('have.attr', 'download', 'first.json');
      cy.get('#uploadGridModalBody [data-upload-download]').should('have.prop', 'href', $link.prop('href'));
    });
    cy.get('#uploadGridModal .file-comment').should('be.visible');
    cy.get('@card').invoke('attr', 'data-upload-item').then(id => {
      cy.get('#uploadGridModal [data-cy="upload-api-link"]').should('have.attr', 'href', `/api/v2/experiments/${experimentId}/uploads/${id}`);
    });
    cy.get('#uploadGridModal pre code').should('have.text', '{}');
    cy.get('#uploadGridModal .btn-close').click();

    cy.get('@card').find('.upload-tile-meta').click();
    cy.get('#uploadGridModalTitle').should('be.visible').and('have.text', 'first.json');
    cy.get('#uploadGridModal .btn-close').click();

    cy.get('@card').find('.upload-tile-name').should('have.focus');
    cy.get('@card').find('.upload-tile-preview > :is(i, svg)').should('be.visible');

    cy.get('@card').find('.upload-tile-actions button').focus();
    cy.press(Cypress.Keyboard.Keys.TAB);
    cy.get('@card').find('.upload-tile-actions a').should('have.focus').and('be.visible');
    cy.get('@card').find('.upload-tile-actions button').click();
    cy.get('#uploadGridModal .file-comment').should('be.visible');
    cy.get('#uploadGridModal .btn-close').click();

    cy.get('@card').find('.upload-tile-comment').click();
    cy.get('#uploadGridModal pre code').should('have.text', '{}');
    cy.get('#uploadGridModalBody .form-control:visible').should('exist');
    cy.get('#uploadGridModal .btn-close').click();
  });

  it('loads independent previews only while More information is expanded in list mode', () => {
    cy.request('PATCH', '/api/v2/users/me', {uploads_layout: 0});
    cy.reload();
    cy.contains('tr[data-upload-item]', 'first.json').as('first');
    cy.contains('tr[data-upload-item]', 'second.json').as('second');
    const toggle = '[data-action="toggle-upload-details"]';
    const details = 'tr.upload-details-row';
    cy.get(details).should('not.exist');
    cy.get('@first').find(toggle).click().should('have.attr', 'aria-expanded', 'true');
    cy.get('@first').next(details).within(() => {
      cy.get('td[colspan="5"]').should('be.visible');
      cy.get('pre code').should('have.text', '{}');
      cy.get('[data-upload-download]').should('have.attr', 'download', 'first.json');
      cy.get('.file-comment').should('be.visible');
      cy.get('[data-cy="upload-api-link"]').should('be.visible').find('.fa-hashtag').should('exist');
    });
    cy.get('@second').find(toggle).click();
    cy.get('@second').next(details).find('pre code').should('have.text', '{}');
    cy.get('[data-action="search-uploads"]').click();
    cy.get('#uploadSearchInput').type('second.json');
    cy.get('@first').next(details).should('not.be.visible');
    cy.get('@second').next(details).should('be.visible');
    cy.get('[data-action="close-upload-search"]').click();
    cy.get('#uploadsTable').siblings('thead').find('th:first-child button').click();
    cy.get('@first').next(details).find('a[download]').should('have.attr', 'download', 'first.json');
    cy.get('@second').next(details).find('a[download]').should('have.attr', 'download', 'second.json');
    cy.get('@first').find(toggle).click().should('have.attr', 'aria-expanded', 'false');
    cy.get(details).should('have.length', 1);
    cy.get('@second').next(details).find('pre code').should('be.visible');
    cy.get('@first').find(toggle).click();
    cy.get('@first').next(details).find('pre code').should('have.text', '{}');
    cy.get('#uploadGridModal').should('not.be.visible');
  });

  it('filters both layouts by filename, upload date and saved comment', () => {
    const search = '#uploadSearchInput';
    const visible = '[data-upload-item]:visible';
    cy.contains('[data-upload-filename]', 'first.json').closest('[data-upload-item]').as('first');
    cy.get('@first').find('.upload-tile-comment').click();
    cy.get('#uploadGridModalBody .form-control:visible').type('Sample preparation').blur();
    cy.get('@first').find('.upload-tile-comment').should('contain.text', 'Sample preparation');
    cy.get('#uploadGridModal .btn-close').click();
    cy.get('[data-action="search-uploads"]').click();
    cy.get(search).should('have.focus').type('SECOND.JSON');
    cy.get(visible).should('have.length', 1).and('contain.text', 'second.json');
    cy.get(search).clear().type('Add a comment');
    cy.get(visible).should('not.exist');
    cy.get('@first').then($file => {
      cy.get(search).clear().type(($file.attr('data-upload-date') ?? '').slice(0, 10));
      cy.get('@first').should('be.visible');
    });
    cy.get(search).clear().type('PREPARATION');
    cy.get(visible).should('have.length', 1).and('contain.text', 'first.json');
    cy.get('[data-action="toggle-uploads-layout"]').click();
    cy.get('tr[data-upload-item]:visible').should('have.length', 1).and('contain.text', 'first.json');
    cy.get(search).should('have.value', 'PREPARATION').type('{esc}');
    cy.get('[data-action="search-uploads"]').should('have.focus');
    cy.get(visible).should('have.length', 2);
    cy.get('tr[data-upload-item] .upload-tile-comment').should('have.css', 'text-align', 'left');
  });

  it('opens the inline editor from the list comment button and reuses an expanded preview', () => {
    cy.get('[data-action="toggle-uploads-layout"]').click();
    cy.contains('tr[data-upload-item]', 'first.json').as('file');
    cy.get('@file').find('button.upload-tile-comment').should('contain.text', 'Add a comment').click();
    cy.get('@file').next('.upload-details-row').find('.form-control:visible').type('My note').blur();
    cy.get('@file').find('button.upload-tile-comment').should('contain.text', 'My note').click();
    cy.get('@file').next('.upload-details-row').find('.form-control:visible').should('have.value', 'My note').clear().blur();
    cy.get('@file').find('button.upload-tile-comment').should('contain.text', 'Add a comment');
    cy.get('#uploadGridModal').should('not.be.visible');
  });

  it('renames an archived upload without including the icon or template whitespace', () => {
    cy.contains('[data-upload-filename]', 'first.json').closest('[data-upload-item]').within(() => {
      cy.get('[data-bs-toggle="dropdown"]').click();
      cy.get('[data-action="archive-upload"]').click();
    });
    cy.get('[data-upload-item]').should('have.length', 1);
    cy.get('[data-action="toggle-uploads-show-archived"]').click();
    cy.get('.is-archived [data-bs-toggle="dropdown"]').click();
    cy.get('.is-archived [data-action="rename-upload"]').click();
    cy.get('.is-archived .upload-tile-caption input').should('have.value', 'first.json').clear().type('changed.json{enter}');
    cy.get('.is-archived [data-upload-filename]').should('have.text', 'changed.json');
    cy.get('.is-archived .fa-box-archive').should('be.visible');
    cy.get('.is-archived .upload-tile-actions a[download]').should('have.attr', 'href').and('include', 'name=changed.json');
  });

  it('blocks both sortables and ignores stale ordering callbacks during a bulk move', () => {
    createGroup('Destination').then(id => {
      let release: () => void;
      const gate = new Promise<void>(resolve => { release = resolve; });
      cy.intercept('PATCH', '**/api/v2/experiments/*/uploads', () => gate).as('move');
      cy.get('[data-upload-checkbox]').check({force: true});
      cy.contains(`${toolbar} button`, 'Move to').click();
      cy.get(`[data-action="move-upload-selection"][data-groupid="${id}"]`).click();
      cy.get('.uploads-sortable.ui-sortable-disabled').should('have.length', 2);
      cy.get('.upload-groups-sortable').should('have.class', 'ui-sortable-disabled');
      cy.get(grid).then($grid => {
        const element = $grid[0];
        const win = element.ownerDocument.defaultView as SortableWindow;
        win.$(element).sortable('option', 'update').call(element);
        release();
      });
      cy.wait('@move');
      cy.get(`${groupBody(id)} [data-upload-item]`).should('have.length', 2);
      cy.get('.uploads-sortable, .upload-groups-sortable').should('not.have.class', 'ui-sortable-disabled');
      cy.get('@move.all').should('have.length', 1);
    });
  });

  it('opens the right player after a grid refresh and removes it on close', () => {
    createGroup('Media').then(id => {
      const body = groupBody(id);
      // A tenth of a second of silent mono PCM at 8 kHz.
      const wav = Cypress.Buffer.concat([
        Cypress.Buffer.from('524946464403000057415645666d74201000000001000100401f0000401f0000010008006461746120030000', 'hex'),
        Cypress.Buffer.alloc(800, 128),
      ]);
      // Record a single colour locally so the test exercises video decoding without a binary fixture.
      cy.then(() => new Promise<ArrayBuffer>((resolve, reject) => {
        const canvas = document.createElement('canvas');
        const stream = canvas.captureStream(10);
        const recorder = new MediaRecorder(stream, {mimeType: 'video/webm'});
        recorder.onerror = reject;
        recorder.ondataavailable = event => resolve(event.data.arrayBuffer());
        recorder.onstop = () => stream.getTracks().forEach(track => track.stop());
        recorder.start();
        canvas.getContext('2d')?.fillRect(0, 0, canvas.width, canvas.height);
        setTimeout(() => recorder.stop(), 500);
      })).then(video => {
        cy.get(`${body} input[type="file"]`).selectFile([
          {contents: wav, fileName: 'sound.wav', mimeType: 'audio/wav'},
          {contents: Cypress.Buffer.from(video), fileName: 'clip.webm', mimeType: 'video/webm'},
        ], {force: true});
      });
      cy.get(`${body} .fa-file-audio`).closest('[data-upload-item]').find('.upload-tile-name').click();
      cy.get('#uploadGridModal audio').should('be.visible').and('have.prop', 'controls', true);
      cy.get('#uploadGridModal audio').its('0.readyState').should('be.gte', 1);
      // A late fragment refresh replaces every tile, but must keep the live player.
      cy.get('#uploadGridModal audio').then($player => {
        cy.get('[data-action="toggle-uploads-show-archived"]').click({force: true});
        cy.get('[data-action="toggle-uploads-show-archived"]').should('have.class', 'btn-secondary');
        cy.get('#uploadGridModal audio').should('be.visible').and($current => {
          expect($current[0]).to.equal($player[0]);
        });
      });
      cy.get('#uploadGridModal .btn-close').click();
      cy.get('#uploadGridModal audio').should('not.exist');
      cy.get(`${body} .fa-file-video`).closest('[data-upload-item]').find('.upload-tile-name').click();
      cy.get('#uploadGridModal video').should('be.visible').and('have.attr', 'src').and('include', 'name=clip.webm');
      cy.get('#uploadGridModal video').its('0.videoWidth').should('be.gt', 0);
      cy.get('#uploadGridModal .btn-close').click();
      cy.get('#uploadGridModal video').should('not.exist');
      cy.get(`${body} .fa-file-audio`).closest('[data-upload-item]').find('.upload-tile-name').click();
      cy.get('#uploadGridModal audio').its('0.readyState').should('be.gte', 1);
      // Simulate another client removing the file, then refresh the list.
      cy.get(`${body} .fa-file-audio`).closest('[data-upload-item]').then($tile => {
        cy.request('DELETE', `/api/v2/experiments/${experimentId}/uploads/${$tile.attr('data-upload-item')}`);
      });
      cy.get('[data-action="toggle-uploads-show-archived"]').click({force: true});
      cy.get('#uploadGridModal').should('not.be.visible');
      cy.get('#uploadGridModal audio').should('not.exist');
    });
  });

  it('keeps only failed files selected and reports one error for a partial archive', () => {
    cy.contains('[data-upload-filename]', 'second.json').closest('[data-upload-item]').then($tile => {
      const id = $tile.attr('data-upload-item');
      cy.intercept('PATCH', `**/api/v2/experiments/${experimentId}/uploads/${id}`, {
        statusCode: 400,
        body: {message: 'Archive rejected'},
      }).as('rejected');
    });
    cy.get('[data-upload-checkbox]').check({force: true});
    cy.contains('[data-upload-batch-menu] button', 'Actions').click();
    cy.get('[data-action="set-selected-uploads-state"][data-upload-state="2"]').click();
    cy.wait('@rejected');
    cy.get('.overlay-error').should('have.length', 1).and('contain.text', 'Archive rejected');
    cy.get('.overlay-success').should('not.exist');
    cy.get('[data-upload-item]').should('have.length', 1).and('contain.text', 'second.json');
    cy.get('[data-upload-checkbox]').should('be.checked');
    cy.get(`${toolbar} button`).first().should('be.enabled');
  });

  it('archives, restores and deletes both files without groups', () => {
    function openActions(state: number) {
      cy.get(`[data-upload-checkbox][data-upload-state="${state}"]`).should('have.length', 2).check({force: true});
      cy.contains('[data-upload-batch-menu] button', 'Actions').click();
    }

    openActions(1);
    cy.get('[data-action="set-selected-uploads-state"][data-upload-state="2"]').click();
    cy.get('[data-upload-item]').should('not.exist');
    cy.get('[data-action="toggle-uploads-show-archived"]').click();
    openActions(2);
    cy.get('[data-action="set-selected-uploads-state"][data-upload-state="1"]').click();
    openActions(1);
    cy.on('window:confirm', message => {
      expect(message).to.eq('Delete 2 selected files?');
      return true;
    });
    cy.get('[data-action="delete-selected-uploads"]').click();
    cy.get('[data-upload-item]').should('not.exist');
  });
});
