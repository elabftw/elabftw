/**
 * @license AGPL-3.0
 * @package elabftw
 */
import { readSeries, type Series } from './tiff-axes';
import type { TiffFrame } from './tiff-worker';

export function viewTiff(viewer: HTMLDivElement, query: string, signal: AbortSignal): void {
  const template = document.querySelector<HTMLTemplateElement>('#tiff-viewer-template');
  viewer.replaceChildren(document.importNode(template.content, true));
  const section = viewer.querySelector('section');
  const canvas = viewer.querySelector<HTMLCanvasElement>('.tiff-stage canvas');
  const context = canvas.getContext('2d');
  const zoom = viewer.querySelector('select');
  const page = viewer.querySelector<HTMLInputElement>('[name=page]');
  const low = viewer.querySelector<HTMLInputElement>('[name=low]');
  const high = viewer.querySelector<HTMLInputElement>('[name=high]');
  const channels = viewer.querySelector('fieldset');
  const bands = channels.querySelector<HTMLElement>('[data-bands]');
  const position = viewer.querySelector<HTMLSelectElement>('[name=position]');
  const time = viewer.querySelector<HTMLInputElement>('[name=time]');
  const depth = viewer.querySelector<HTMLInputElement>('[name=depth]');
  let series: Series[] = [];
  const pixel = viewer.querySelector('[data-pixel]');
  const status = viewer.querySelector<HTMLElement>('[role=status]');
  const worker = new Worker(new URL('./tiff-worker.ts', import.meta.url));
  const observer = new ResizeObserver(resize);
  const timeout = window.setTimeout(() => fail('decode'), 60000);

  function stop() {
    clearTimeout(timeout);
    worker.terminate();
    observer.disconnect();
  }

  function fail(reason: 'size' | 'decode') {
    stop();
    status.hidden = true;
    section.hidden = true;
    viewer.querySelector<HTMLElement>(`[data-error=${reason}]`).hidden = false;
  }

  worker.onerror = () => fail('decode');

  function resize() {
    const stage = canvas.parentElement;
    const scale = Number(zoom.value) || Math.min(stage.clientWidth / canvas.width, stage.clientHeight / canvas.height);
    canvas.style.width = `${canvas.width * scale}px`;
    canvas.style.height = `${canvas.height * scale}px`;
  }
  zoom.onchange = resize;
  signal.addEventListener('abort', stop, { once: true });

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
    viewer.querySelector('[data-info]').textContent = `${imageInfo} × ${count}`;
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

  function setupHistogram(histogram: Uint32Array, min: number, max: number) {
    const plot = section.querySelector<HTMLCanvasElement>('.tiff-histogram');
    plot.hidden = false;
    const bars = plot.getContext('2d');
    const scale = plot.height / Math.log1p(Math.max(...histogram));
    const clamp = (n: number) => Math.max(0, Math.min(1, n));
    const positionOf = (input: HTMLInputElement) => clamp((input.valueAsNumber - min) / (max - min));
    plot.onpointerdown = event => {
      if (event.button !== 0 || plot.onpointermove) return;
      const { left, width } = plot.getBoundingClientRect();
      const fraction = (e: PointerEvent) => clamp((e.clientX - left) / width);
      const input = fraction(event) <= (positionOf(low) + positionOf(high)) / 2 ? low : high;
      plot.setPointerCapture(event.pointerId);
      plot.onpointermove = move => {
        if (move.pointerId !== event.pointerId) return;
        const value = min + fraction(move) * (max - min);
        if (input === low ? value >= high.valueAsNumber : value <= low.valueAsNumber) return;
        input.valueAsNumber = value;
        refresh();
      };
      plot.onpointerup = plot.onpointercancel = plot.onlostpointercapture = end => {
        if (end.pointerId === event.pointerId) plot.onpointermove = null;
      };
    };

    return () => {
      bars.clearRect(0, 0, plot.width, plot.height);
      bars.fillStyle = 'white';
      histogram.forEach((count, x) => bars.fillRect(x, plot.height, 1, -scale * Math.log1p(count)));
      bars.fillStyle = 'red';
      for (const input of [low, high]) {
        const x = Math.round(positionOf(input) * (plot.width - 1));
        bars.fillRect(Math.max(0, Math.min(plot.width - 3, x - 1)), 0, 3, plot.height);
      }
    };
  }

  let drawHistogram: () => void;
  let rendering = false;
  let pending = false;
  function refresh() {
    const valid = low.valueAsNumber < high.valueAsNumber;
    low.classList.toggle('is-invalid', !valid);
    high.classList.toggle('is-invalid', !valid);
    if (!valid) return;
    drawHistogram?.();
    if (![page, time, depth].every(input => input.checkValidity())) return;
    // Keep only the latest settings while the worker renders a large plane.
    if (rendering) {
      pending = true;
      return;
    }
    rendering = true;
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
      rendering = false;
      if (pending) {
        pending = false;
        refresh();
      }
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
    const { low: min, high: max, histogram } = data;
    if (histogram) {
      drawHistogram = setupHistogram(histogram, min, max);
    }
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
  worker.postMessage({ query });
}
