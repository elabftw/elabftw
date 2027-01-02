/**
 * @license AGPL-3.0
 * @package elabftw
 */
export const maxTiffBytes = 128 * 1024 * 1024;

// Streamed downloads can omit Content-Length. Enforce the limit on the bytes we actually receive.
export async function readTiffFile(response: Response, limit = maxTiffBytes): Promise<Uint8Array> {
  if (!response.ok || !response.body) throw new Error();
  const reader = response.body.getReader();
  if (Number(response.headers.get('Content-Length')) > limit) {
    await reader.cancel();
    throw new RangeError();
  }
  const chunks: Uint8Array[] = [];
  let size = 0;
  for (let part = await reader.read(); !part.done; part = await reader.read()) {
    size += part.value.byteLength;
    if (size > limit) {
      await reader.cancel();
      throw new RangeError();
    }
    chunks.push(part.value);
  }
  const file = new Uint8Array(size);
  let offset = 0;
  for (const chunk of chunks) {
    file.set(chunk, offset);
    offset += chunk.byteLength;
  }
  return file;
}
