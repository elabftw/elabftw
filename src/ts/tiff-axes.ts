/**
 * @license AGPL-3.0
 * @package elabftw
 */
import type { TiffFrame } from './tiff-worker';

export type Series = {
  name: string;
  times: number;
  depths: number;
  channels: { name: string; color: number }[];
  planes: (time: number, depth: number) => number[];
};

// A hidden axis must still pass validation after switching series.
export function setAxis(input: HTMLInputElement, count: number) {
  input.max = String(count);
  const value = input.valueAsNumber;
  input.valueAsNumber = Number.isInteger(value) ? Math.max(1, Math.min(value, count)) : 1;
  input.parentElement.hidden = count === 1;
  input.parentElement.querySelector('span').textContent = `/ ${count}`;
}

const palette = [0xff4040, 0x40ff40, 0x4080ff, 0xff40ff, 0x40ffff, 0xffff40];

function channels(count: number, elements: Element[] = []) {
  return Array.from({ length: count }, (_, i) => {
    const element = elements[i];
    // OME stores signed 32-bit RGBA. The low byte is opacity.
    const color = Number(element?.getAttribute('Color')) >>> 8;
    return {
      name: element?.getAttribute('Name') || `C${i + 1}`,
      color: color || palette[i % palette.length],
    };
  });
}

// ITK exposes a flat page stack. Only replace page navigation when every
// decoded page maps unambiguously to one plane in this file.
export function readSeries({ description, width, height, pages, components }: Pick<TiffFrame, 'description' | 'width' | 'height' | 'pages' | 'components'>): Series[] {
  if (typeof description !== 'string' || description.length > 4 * 1024 * 1024) return [];
  if (description.startsWith('ImageJ=')) {
    const fields = new URLSearchParams(description.split(/\r?\n/).join('&'));
    const [count, depths, times] = ['channels', 'slices', 'frames'].map(key => Number(fields.get(key) ?? 1));
    if (![count, depths, times].every(n => Number.isSafeInteger(n) && n > 0)
      || count * depths * times !== pages || (components > 1 && count !== 1)) return [];
    return [{
      name: '', times, depths, channels: channels(count),
      planes: (t, z) => Array.from({ length: count }, (_, c) => (t * depths + z) * count + c),
    }];
  }
  if (!description.trimStart().startsWith('<') || /<!DOCTYPE/i.test(description)) return [];
  const root = new DOMParser().parseFromString(description, 'application/xml').documentElement;
  if (root.localName !== 'OME') return [];
  const children = (parent: Element, tag: string) => Array.from(parent.children).filter(el => el.localName === tag);
  const used = new Set<number>();
  const series: Series[] = [];
  for (const image of children(root, 'Image')) {
    const pixels = children(image, 'Pixels')[0];
    if (!pixels || Number(pixels.getAttribute('SizeX')) !== width || Number(pixels.getAttribute('SizeY')) !== height) return [];
    const order = pixels.getAttribute('DimensionOrder') ?? '';
    if (!/^XY(CZT|CTZ|ZCT|ZTC|TCZ|TZC)$/.test(order)) return [];
    const sizes: Record<string, number> = {
      C: Number(pixels.getAttribute('SizeC')) / components,
      Z: Number(pixels.getAttribute('SizeZ')),
      T: Number(pixels.getAttribute('SizeT')),
    };
    const total = sizes.C * sizes.Z * sizes.T;
    const elements = children(pixels, 'Channel');
    if (!Object.values(sizes).every(n => Number.isSafeInteger(n) && n > 0)
      || total > pages - used.size || (components > 1 && sizes.C !== 1)
      || (elements.length && elements.length !== sizes.C)
      || elements.some(el => Number(el.getAttribute('SamplesPerPixel') ?? 1) !== components)) return [];

    // After XY, DimensionOrder lists the fastest varying axis first.
    const stride: Record<string, number> = {};
    let step = 1;
    for (const axis of order.slice(2)) {
      stride[axis] = step;
      step *= sizes[axis];
    }
    const ifds = new Int32Array(total).fill(-1);
    for (const block of children(pixels, 'TiffData')) {
      if (children(block, 'UUID').some(id => id.textContent.trim() !== root.getAttribute('UUID'))) return [];
      const ifd = Number(block.getAttribute('IFD'));
      const count = Number(block.getAttribute('PlaneCount') ?? (block.hasAttribute('IFD') ? 1 : pages));
      let start = 0;
      for (const axis of order.slice(2)) {
        const first = Number(block.getAttribute('First' + axis));
        if (!Number.isInteger(first) || first < 0 || first >= sizes[axis]) return [];
        start += first * stride[axis];
      }
      if (!Number.isInteger(ifd) || ifd < 0 || !Number.isInteger(count) || count < 1
        || start + count > total || ifd + count > pages) return [];
      for (let i = 0; i < count; i++) {
        if (used.has(ifd + i) || ifds[start + i] !== -1) return [];
        used.add(ifd + i);
        ifds[start + i] = ifd + i;
      }
    }
    if (ifds.includes(-1)) return [];
    series.push({
      name: image.getAttribute('Name') ?? '',
      times: sizes.T, depths: sizes.Z, channels: channels(sizes.C, elements),
      planes: (t, z) => Array.from({ length: sizes.C }, (_, c) => ifds[t * stride.T + z * stride.Z + c * stride.C]),
    });
  }
  return used.size === pages ? series : [];
}
