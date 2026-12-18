/**
 * @license AGPL-3.0
 * @package elabftw
 */
// Fetch the published archive through Yarn without resolving the dependencies
// of its JS API. The worker uses only the standalone TIFF pipeline.
const version = '1.6.1';
module.exports = {
  name: 'plugin-itk',
  version,
  factory: require => {
    const { Cache, ThrowReport, structUtils } = require('@yarnpkg/core');
    const { ppath, xfs } = require('@yarnpkg/fslib');
    const { createHash } = require('crypto');
    const { zstdDecompressSync } = require('zlib');

    async function afterAllInstalled(project) {
      const locator = structUtils.parseLocator(`@itk-wasm/image-io@npm:${version}`);
      const fetcher = project.configuration.makeFetcher();
      const cache = await Cache.find(project.configuration);
      const { packageFs, prefixPath, releaseFs } = await fetcher.fetch(locator, {
        project, fetcher, cache, report: new ThrowReport(), checksums: new Map(),
      });
      try {
        const read = (file, digest) => {
          const content = packageFs.readFileSync(ppath.join(prefixPath, file));
          if (createHash('sha256').update(content).digest('hex') !== digest) {
            throw new Error(`ITK-Wasm ${version} checksum mismatch for ${file}`);
          }
          return content;
        };
        const pipeline = 'dist/pipelines/tiff-read-image';
        const js = read(pipeline + '.js', '89642f03524183fa821f89704a26208e74683ea751f08143bae953c60454862b');
        const wasm = read(pipeline + '.wasm.zst', '13ab6294ac9f348e5b4aab950a6caf4a6c91649bcc5945d29f7a5f3959a6b275');
        const license = read('LICENSE', 'aac73b3148f6d1d7111dbca32099f68d26c644c6813ae1e4f05f6579aa2663fe');
        const dir = ppath.join(project.cwd, 'web/assets/itk');
        await xfs.mkdirPromise(dir, { recursive: true });
        const base = ppath.join(dir, `tiff-${version}`);
        await xfs.changeFilePromise(base + '.js', js);
        await xfs.changeFilePromise(base + '.wasm', zstdDecompressSync(wasm));
        await xfs.changeFilePromise(base + '.LICENSE.txt', license);
      } finally {
        releaseFs?.();
      }
    }

    return { default: { hooks: { afterAllInstalled } } };
  },
};
