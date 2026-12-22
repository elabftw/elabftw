/**
 * @license AGPL-3.0
 * @package elabftw
 */
import { readSeries, type Series } from './tiff-axes';
import type { TiffFrame } from './tiff-worker';

export function viewTiff(url: string) {
  const template = document.querySelector<HTMLTemplateElement>('#tiff-viewer-template');
  const dialog = template.content.querySelector('dialog').cloneNode(true) as HTMLDialogElement;
  const section = dialog.querySelector('section');
  const canvas = dialog.querySelector<HTMLCanvasElement>('.tiff-stage canvas');
  const context = canvas.getContext('2d');
  const zoom = dialog.querySelector('select');
  const page = dialog.querySelector<HTMLInputElement>('[name=page]');
  const low = dialog.querySelector<HTMLInputElement>('[name=low]');
  const high = dialog.querySelector<HTMLInputElement>('[name=high]');
  const channels = dialog.querySelector('fieldset');
  const bands = channels.querySelector<HTMLElement>('[data-bands]');
  const position = dialog.querySelector<HTMLSelectElement>('[name=position]');
  const time = dialog.querySelector<HTMLInputElement>('[name=time]');
  const depth = dialog.querySelector<HTMLInputElement>('[name=depth]');
  let series: Series[] = [];
  const pixel = dialog.querySelector('[data-pixel]');
  const status = dialog.querySelector<HTMLElement>('[role=status]');
  dialog.querySelector('strong').textContent = new URL(url).searchParams.get('name');
  document.body.append(dialog);
  dialog.showModal();
  const worker = new Worker(new URL('./tiff-worker.ts', import.meta.url));
  const timeout = window.setTimeout(() => fail('decode'), 60000);

  function stop() {
    clearTimeout(timeout);
    worker.terminate();
  }

  function fail(reason: 'size' | 'decode') {
    stop();
    status.hidden = true;
    section.hidden = true;
    dialog.querySelector<HTMLElement>(`[data-error=${reason}]`).hidden = false;
  }

  dialog.querySelector('button').onclick = () => dialog.close();
  dialog.onclose = () => {
    stop();
    dialog.remove();
  };
  worker.onerror = () => fail('decode');

  const resize = () => {
    const stage = canvas.parentElement;
    const scale = Number(zoom.value) || Math.min(stage.clientWidth / canvas.width, stage.clientHeight / canvas.height);
    canvas.style.width = `${canvas.width * scale}px`;
    canvas.style.height = `${canvas.height * scale}px`;
  };
  zoom.onchange = resize;
  const observer = new ResizeObserver(resize);
  dialog.addEventListener('close', () => observer.disconnect());

  function setAxis(input: HTMLInputElement, count: number) {
    input.max = String(count);
    input.valueAsNumber = Math.min(input.valueAsNumber || 1, count);
    input.parentElement.hidden = count === 1;
    input.parentElement.querySelector('span').textContent = `/ ${count}`;
  }

  let planes = [0];
  let imageInfo = '';
  let frameComponents = 1;
  function showInfo(count: number) {
    dialog.querySelector('[data-info]').textContent = `${imageInfo} × ${count}`;
  }

  function selectSeries() {
    const current = series[position.selectedIndex];
    setAxis(time, current.times);
    setAxis(depth, current.depths);
    if (frameComponents > 1) return refresh();
    showInfo(current.channels.length);
    const previous = Array.from(bands.querySelectorAll('input'), input => input.checked);
    bands.replaceChildren();
    if (current.channels.length > 1) {
      channels.hidden = false;
      current.channels.forEach(({ name, color }, i) => {
        const label = document.createElement('label');
        label.className = 'mr-2 mb-0';
        const input = document.createElement('input');
        input.type = 'checkbox';
        input.name = `channel-${i + 1}`;
        input.checked = previous[i] ?? true;
        const swatch = document.createElement('span');
        swatch.className = 'mx-1';
        swatch.textContent = '■';
        swatch.style.color = '#' + color.toString(16).padStart(6, '0');
        label.append(input, swatch, name);
        bands.append(label);
      });
    } else {
      channels.hidden = true;
    }
    refresh();
  }
  position.onchange = selectSeries;

  function refresh() {
    const valid = low.valueAsNumber < high.valueAsNumber;
    low.classList.toggle('is-invalid', !valid);
    high.classList.toggle('is-invalid', !valid);
    if (!valid || ![page, time, depth].every(input => input.checkValidity())) return;
    const current = series[position.selectedIndex];
    planes = current ? current.planes(time.valueAsNumber - 1, depth.valueAsNumber - 1) : [page.valueAsNumber - 1];
    const colors = Array.from(channels.querySelectorAll('input'), (input, i) => {
      if (!input.checked) return 0;
      return planes.length === 1 ? 1 : current.channels[i].color;
    });
    pixel.textContent = '';
    worker.postMessage({
      planes, colors, low: low.valueAsNumber, high: high.valueAsNumber,
    });
  }
  channels.onchange = refresh;
  page.onchange = time.onchange = depth.onchange = low.onchange = high.onchange = refresh;
  canvas.onpointermove = event => {
    const rect = canvas.getBoundingClientRect();
    const x = Math.floor((event.clientX - rect.left) * canvas.width / rect.width);
    const y = Math.floor((event.clientY - rect.top) * canvas.height / rect.height);
    if (x >= 0 && x < canvas.width && y >= 0 && y < canvas.height) {
      worker.postMessage({ planes, x, y });
    }
  };
  canvas.onpointerleave = () => pixel.textContent = '';

  type Reply = TiffFrame | { rgba: Uint8ClampedArray<ArrayBuffer> } | { error: 'size' | 'decode' } | { x: number; y: number; values: number[] };
  worker.onmessage = ({ data }: MessageEvent<Reply>) => {
    if ('error' in data) return fail(data.error);
    if ('values' in data) {
      pixel.textContent = `x ${data.x}   y ${data.y}   [${data.values.join(', ')}]`;
      return;
    }
    if ('rgba' in data) {
      clearTimeout(timeout);
      context.putImageData(new ImageData(data.rgba, canvas.width, canvas.height), 0, 0);
      if (section.hidden) {
        status.hidden = true;
        section.hidden = false;
        observer.observe(canvas.parentElement);
        resize();
      }
      return;
    }
    const { width, height, pages, componentType, components } = data;
    canvas.width = width;
    canvas.height = height;
    series = readSeries(data);
    channels.hidden = components === 1;
    if (components === 1) channels.querySelectorAll('label').forEach(label => label.remove());
    setAxis(page, series.length ? 1 : pages);
    position.parentElement.hidden = series.length < 2;
    series.forEach(({ name }, i) => position.add(new Option(name || String(i + 1), String(i))));
    imageInfo = `${width} × ${height} px · ${componentType}`;
    frameComponents = components;
    showInfo(components);
    if (data.histogram) {
      const plot = section.querySelector('canvas');
      plot.hidden = false;
      const bars = plot.getContext('2d');
      bars.fillStyle = 'white';
      const scale = plot.height / Math.log1p(Math.max(...data.histogram));
      data.histogram.forEach((count, x) => bars.fillRect(x, plot.height, 1, -scale * Math.log1p(count)));
    }
    const { low: min, high: max } = data;
    const reset = () => {
      low.valueAsNumber = min;
      high.valueAsNumber = max;
    };
    reset();
    section.querySelector('button').onclick = () => {
      reset();
      refresh();
    };
    if (series.length) selectSeries();
    else refresh();
  };
  worker.postMessage({ url });
}
