/**
 * @license AGPL-3.0
 * @package elabftw
 */
declare const TIFF_ASSET: string;

const types = {
  uint8: Uint8Array, int8: Int8Array,
  uint16: Uint16Array, int16: Int16Array,
  uint32: Uint32Array, int32: Int32Array,
  float32: Float32Array, float64: Float64Array,
};
type Samples = InstanceType<typeof types[keyof typeof types]>;
type Header = {
  size: number[];
  metadata: [string, string][];
  imageType: { components: number; componentType: keyof typeof types; pixelType: string };
};
export type TiffFrame = {
  width: number;
  height: number;
  pages: number;
  componentType: string;
  components: number;
  low: number;
  high: number;
  histogram?: Uint32Array;
  description: string;
};

const maxBytes = 128 * 1024 * 1024;
const maxPixels = 16 * 1024 * 1024;
let samples: Samples;
let frame: TiffFrame;

async function decode(query: string) {
  // The worker lives in web/assets. Only the download parameters come from the viewer.
  const response = await fetch(`../app/download.php?${query}`, { mode: 'same-origin', redirect: 'error' });
  if (!response.ok) throw new Error();
  if (Number(response.headers.get('Content-Length')) > maxBytes) throw new RangeError();
  const file = await response.blob();
  if (file.size > maxBytes) throw new RangeError();

  // Use ITK's generated TIFF pipeline directly so the samples stay in WASM
  // memory. Only the displayed plane crosses the worker boundary.
  const base = new URL(TIFF_ASSET, self.location.href).href;
  const { default: createReader } = await import(base + '.js');
  const wasm = await fetch(base + '.wasm');
  if (!wasm.ok) throw new Error();
  const itk = await createReader({ wasmBinary: await wasm.arrayBuffer() });
  itk.fs_writeFile('image.tif', new Uint8Array(await file.arrayBuffer()));
  const read = (info: boolean): Header => {
    // ITK output 0 is the readability flag, output 1 is the image.
    const args = ['image.tif', '0', '1', '--memory-io'];
    if (info) args.push('--information-only');
    if (itk.callMain(args) !== 0) throw new Error();
    return JSON.parse(itk.UTF8ToString(itk._itk_wasm_output_json_address(0, 1)));
  };
  const { size, imageType, metadata } = read(true);
  const description = new Map(metadata ?? []).get('ImageDescription') ?? '';
  const [width, height, pages = 1] = size;
  const { components, componentType, pixelType } = imageType;
  const ArrayType = types[componentType];
  const count = width * height * pages * components;
  if (!ArrayType || size.length > 3 || !size.every(n => Number.isSafeInteger(n) && n > 0)
    || ![1, 3, 4].includes(components) || !['Scalar', 'RGB', 'RGBA'].includes(pixelType)) throw new Error();
  if (width > 16384 || height > 16384 || width * height > maxPixels || count * ArrayType.BYTES_PER_ELEMENT > maxBytes) {
    throw new RangeError();
  }

  itk._itk_wasm_free_all();
  read(false);
  if (itk._itk_wasm_output_array_size(0, 1, 0) !== count * ArrayType.BYTES_PER_ELEMENT) throw new Error();
  samples = new ArrayType(itk.HEAPU8.buffer, itk._itk_wasm_output_array_address(0, 1, 0), count);

  // One window for the whole stack preserves relative intensities between pages.
  let low = Infinity;
  let high = -Infinity;
  for (let i = 0; i < samples.length; i++) {
    if (components === 4 && i % 4 === 3) continue;
    const value = samples[i];
    if (!Number.isFinite(value)) continue;
    low = Math.min(low, value);
    high = Math.max(high, value);
  }
  if (!Number.isFinite(low)) throw new Error();
  if (components > 1 && (componentType === 'uint8' || componentType === 'uint16')) {
    low = 0;
    high = componentType === 'uint8' ? 255 : 65535;
  }
  if (low === high) {
    low = Math.min(low, 0);
    high = Math.max(high, 1);
  }
  frame = { description, width, height, pages, componentType, components, low, high };
  if (components === 1) {
    // Bin the original values once, independently of the display window.
    frame.histogram = new Uint32Array(256);
    for (const sample of samples) {
      if (!Number.isFinite(sample)) continue;
      const bin = Math.min(255, Math.floor(256 * ((sample - low) / (high - low))));
      frame.histogram[bin]++;
    }
  }
}

// Separate grayscale planes are composited additively in their display colors.
// Clip after windowing each sample. Raw values stay available for inspection.
function composite(rgba: Uint8ClampedArray, planes: number[], colors: number[], low: number, scale: number) {
  const pixels = frame.width * frame.height;
  const active = planes.flatMap((page, c) => {
    const color = colors[c];
    return color ? [{ offset: page * pixels, r: color >> 16, g: (color >> 8) & 255, b: color & 255 }] : [];
  });
  for (let i = 0; i < pixels; i++) {
    let r = 0, g = 0, b = 0;
    for (const channel of active) {
      const value = samples[channel.offset + i];
      if (!Number.isFinite(value)) continue;
      const intensity = Math.min(1, Math.max(0, (value - low) * scale / 255));
      r += intensity * channel.r;
      g += intensity * channel.g;
      b += intensity * channel.b;
    }
    rgba[4 * i] = r;
    rgba[4 * i + 1] = g;
    rgba[4 * i + 2] = b;
    rgba[4 * i + 3] = 255;
  }
}

function render(planes: number[], low: number, high: number, colors: number[]) {
  const { width, height, components, componentType } = frame;
  const rgba = new Uint8ClampedArray(width * height * 4);
  const scale = 255 / (high - low);
  if (planes.length > 1) {
    composite(rgba, planes, colors, low, scale);
    return rgba;
  }
  const [red, green, blue] = colors;
  const alphaScale = componentType === 'uint16' ? 1 / 257 : componentType === 'uint8' ? 1 : 255;
  let i = planes[0] * width * height * components;
  for (let j = 0; j < rgba.length; j += 4, i += components) {
    if (components === 1) {
      rgba[j] = rgba[j + 1] = rgba[j + 2] = (samples[i] - low) * scale;
    } else {
      rgba[j] = red ? (samples[i] - low) * scale : 0;
      rgba[j + 1] = green ? (samples[i + 1] - low) * scale : 0;
      rgba[j + 2] = blue ? (samples[i + 2] - low) * scale : 0;
    }
    rgba[j + 3] = components === 4 ? samples[i + 3] * alphaScale : 255;
  }
  return rgba;
}

self.onmessage = async event => {
  // Dedicated workers receive messages through an implicit MessagePort with an empty origin.
  if (!event.isTrusted || event.origin !== '') return;
  const { data } = event;
  try {
    if (typeof data.query === 'string') {
      await decode(data.query);
      self.postMessage(frame);
    } else if (data.x !== undefined) {
      const { width, height, components } = frame;
      const values = data.planes.flatMap((page: number) => {
        const i = ((page * height + data.y) * width + data.x) * components;
        return Array.from(samples.subarray(i, i + components));
      });
      self.postMessage({ x: data.x, y: data.y, values });
    } else {
      const rgba = render(data.planes, data.low, data.high, data.colors);
      self.postMessage({ rgba }, { transfer: [rgba.buffer] });
    }
  } catch (error) {
    self.postMessage({ error: error instanceof RangeError ? 'size' : 'decode' });
  }
};
