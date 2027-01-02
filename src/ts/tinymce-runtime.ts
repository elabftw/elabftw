/**
 * @author Nicolas CARPi @ Deltablot
 * @copyright 2026 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import type TinyMCE from 'tinymce/tinymce';

// Twig loads the deferred vendor bundle before main only on rich text pages.
const tinymce = (window as Window & { tinymce?: typeof TinyMCE }).tinymce;
export default tinymce;
