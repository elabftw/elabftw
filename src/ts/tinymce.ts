/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import tinymce from 'tinymce/tinymce';
import { enableTinyTexCompletion } from './tinyTexCompletion';
import type { Editor } from 'tinymce/tinymce';
import DOMPurify from 'dompurify';
import { DateTime } from 'luxon';
import i18next from './i18n';
import 'tinymce/models/dom';
import 'tinymce/icons/default';
import 'tinymce/themes/silver';
// Note about tinymce css stuff: this page https://www.tiny.cloud/docs/tinymce/6/webpack-es6-npm/ just doesn't work as advertised
// so it's easier to simply copy/extract the css files to web/assets/tinymce_skins instead via the yarn-plugin-tinymce.js
import 'tinymce/plugins/accordion';
import 'tinymce/plugins/advlist';
import 'tinymce/plugins/anchor';
import 'tinymce/plugins/autolink';
import 'tinymce/plugins/autoresize';
import 'tinymce/plugins/autosave';
import 'tinymce/plugins/charmap';
import 'tinymce/plugins/code';
import 'tinymce/plugins/codesample';
import 'tinymce/plugins/emoticons';
import 'tinymce/plugins/fullscreen';
import 'tinymce/plugins/image';
import 'tinymce/plugins/insertdatetime';
import 'tinymce/plugins/link';
import 'tinymce/plugins/lists';
import 'tinymce/plugins/media';
import 'tinymce/plugins/pagebreak';
import 'tinymce/plugins/preview';
import 'tinymce/plugins/save';
import 'tinymce/plugins/searchreplace';
import 'tinymce/plugins/table';
import 'tinymce/plugins/visualblocks';
import 'tinymce/plugins/visualchars';
import '../js/tinymce-langs/ca_ES.js';
import '../js/tinymce-langs/cs_CZ.js';
import '../js/tinymce-langs/de_DE.js';
import '../js/tinymce-langs/el_GR.js';
import '../js/tinymce-langs/en_GB.js';
import '../js/tinymce-langs/en_US.js';
import '../js/tinymce-langs/es_ES.js';
import '../js/tinymce-langs/et_EE.js';
import '../js/tinymce-langs/fi_FI.js';
import '../js/tinymce-langs/fr_FR.js';
import '../js/tinymce-langs/hr_HR.js';
import '../js/tinymce-langs/id_ID.js';
import '../js/tinymce-langs/it_IT.js';
import '../js/tinymce-langs/ja_JP.js';
import '../js/tinymce-langs/ko_KR.js';
import '../js/tinymce-langs/nl_BE.js';
import '../js/tinymce-langs/pl_PL.js';
import '../js/tinymce-langs/pt_BR.js';
import '../js/tinymce-langs/pt_PT.js';
import '../js/tinymce-langs/ru_RU.js';
import '../js/tinymce-langs/sk_SK.js';
import '../js/tinymce-langs/sl_SI.js';
import '../js/tinymce-langs/sv_SE.js';
import '../js/tinymce-langs/uk_UA.js';
import '../js/tinymce-langs/uz_UZ.js';
import '../js/tinymce-langs/zh_CN.js';
import '../js/tinymce-langs/zh_TW.js';
import '../js/tinymce-plugins/mention/plugin.js';
import { EntityType, Model } from './interfaces';
import { reloadElements, escapeExtendedQuery, updateEntityBody, getNewIdFromPostRequest } from './misc';
import { ApiC } from './api';
import { isSortable } from './TableSorting.class';
import type { MathJaxObject } from '@mathjax/src/js/components/startup.js';
declare const MathJax: MathJaxObject;
import { entity } from './getEntity';
import { isDarkTheme } from './theme';
import { getClipboardImages, getPastedImageName, getUploadUrl, uploadFileToEntity } from './pasteImage';

// AUTOSAVE
const doneTypingInterval = 7000;  // time in ms between end of typing and save

function getNow(): DateTime {
  const locale = document.getElementById('user-prefs').dataset.jslang;
  return DateTime.now().setLocale(locale);
}

function getDatetime(): string {
  const useIso = document.getElementById('user-prefs').dataset.isodate;
  if (useIso === '1') {
    const fullDatetime = getNow().toISO({ includeOffset: false });
    // now we remove the milliseconds from that string
    // 2021-04-23T18:57:28.633  ->  2021-04-23T18:57:28
    return fullDatetime.slice(0, -4);
  }
  return getNow().toLocaleString(DateTime.DATETIME_MED_WITH_WEEKDAY);
}

// ctrl-shift-D will add the date in the tinymce editor
function addDatetimeOnCursor(): void {
  tinymce.activeEditor.execCommand('mceInsertContent', false, `${getDatetime()} `);
}

function isOverCharLimit(): boolean {
  const body = tinymce.get(0).getBody();
  const text = (body.innerText || body.textContent).trim();
  return text.length > 1000000;
}

// user finished typing, save work
function doneTyping(): void {
  if (isOverCharLimit()) {
    alert('Too many characters!!! Cannot save properly!!!');
    return;
  }
  updateEntityBody();
}

// Object to hold control data for selected image
const tinymceEditImage = {
  selected: false,
  uploadId: 0,
  filename: 'unknown.png',
  reset: function(): void {
    this.selected = false;
    this.uploadId = 0;
    this.filename = 'unknown.png';
  },
};

// see issue about adding an interface for this object: https://github.com/tinymce/tinymce/issues/7982
interface TinyMCEBlobInfo {
  blob(): Blob;
  filename(): string;
}

/**
 * This function handles image uploads dropped in the editor or uploaded with the Image plugin
 */
const imagesUploadHandler = (blobInfo: TinyMCEBlobInfo) => new Promise((resolve, reject) => {
  // Edgecase for editing an image using tinymce ImageTools
  // Check if it was selected. This is set by an event hook below
  // uploadId is only set when the selected image is an existing upload
  if (tinymceEditImage.selected === true && tinymceEditImage.uploadId !== 0) {
    // Note: confirm will trigger the SelectionChange event hook below again
    if (confirm(i18next.t('replace-edited-file'))) {
      const formData = new FormData();
      const newfilecontent = new File(
        [blobInfo.blob()],
        tinymceEditImage.filename,
        { lastModified: new Date().getTime(), type: blobInfo.blob().type },
      );
      formData.set('file', newfilecontent);
      // prevent the browser from redirecting us
      formData.set('extraParam', 'noRedirect');
      // because the upload id is set this will replace the file directly
      fetch(`api/v2/${entity.type}/${entity.id}/${Model.Upload}/${tinymceEditImage.uploadId}`, {
        method: 'POST',
        body: formData,
      }).then(resp => {
        const newId = getNewIdFromPostRequest(resp);
        // fetch info about the newly created upload
        return ApiC.getJson(`${entity.type}/${entity.id}/${Model.Upload}/${newId}`);
      }).then(json => {
        resolve(getUploadUrl(json));
        // save here because using the old real_name will not return anything from the db (status is archived now)
        updateEntityBody();
        reloadElements(['uploadsDiv']);
      });
    } else {
      // Revert changes if confirm is cancelled
      // ToDo: several times undo, e.g. if user rotated twice 90° but does not confirm the change
      tinymce.activeEditor.undoManager.undo();
      reject('Action cancelled');
    }
  } else {
    // tinymce names pasted/dropped images "mceclip0.png" (images_reuse_filename is off) and data uri images "blobid...", so give them a meaningful name
    const blob = blobInfo.blob();
    const filename = /^(mceclip|blobid)/.test(blobInfo.filename()) ? getPastedImageName(blob.type) : blobInfo.filename();
    // tinymce shows its own error notification on reject, so don't show the api one too
    uploadFileToEntity(blob, filename, false).then(url => {
      resolve(url);
      // tinymce swaps the blob src for the url once this promise resolves: save after that so the upload is referenced in the body
      window.setTimeout(() => updateEntityBody(), 0);
    }).catch(error => reject({ message: error.message, remove: true }));
  }
});

// a tiled, faint background telling the user they are editing a template and not a real entry
// the label comes from the server so it is translated; empty string if the editor has no watermark
export function getEditorWatermark(): string {
  const label = document.getElementById('entityBodyEditorDiv')?.dataset.watermark;
  if (!label) {
    return '';
  }
  const escaped = label.replace(/[&<>"']/g, c => `&#${c.charCodeAt(0)};`);
  // mid gray at low opacity reads on both light and dark themes
  const svg = `<svg xmlns='http://www.w3.org/2000/svg' width='360' height='240'><text x='180' y='120' text-anchor='middle' dominant-baseline='middle' transform='rotate(-30 180 120)' font-family='sans-serif' font-size='48' font-weight='bold' letter-spacing='4' fill='#888' fill-opacity='0.15'>${escaped.toUpperCase()}</text></svg>`;
  return `url("data:image/svg+xml,${encodeURIComponent(svg)}")`;
}

async function openTemplateDialog(editor: Editor, endpoint: EntityType): Promise<void> {
  const templates = await ApiC.getJson<{ title: string; body: string }[]>(endpoint, { full: 1 });
  if (editor.removed) {
    return;
  }
  if (!templates.length) {
    editor.windowManager.alert(i18next.t('no-templates'));
    return;
  }

  // The dialog iframe receives HTML directly, outside the editor's content filter.
  const preview = (index: string) => DOMPurify.sanitize(templates[Number(index)].body ?? '', {
    USE_PROFILES: { html: true },
    FORBID_TAGS: ['style', 'form'],
  });
  editor.windowManager.open({
    title: i18next.t('insert-template'),
    size: 'large',
    body: {
      type: 'panel',
      items: [
        {
          type: 'listbox',
          name: 'template',
          label: i18next.t('templates'),
          items: templates.map((tpl, index) => ({ text: tpl.title, value: String(index) })),
        },
        { type: 'iframe', name: 'preview', label: i18next.t('preview'), sandboxed: true },
      ],
    },
    initialData: { template: '0', preview: preview('0') },
    buttons: [
      { type: 'cancel', text: i18next.t('cancel') },
      { type: 'submit', text: i18next.t('save'), primary: true },
    ],
    onChange: (api, details) => {
      if (details.name === 'template') {
        api.setData({ preview: preview(api.getData().template) });
      }
    },
    onSubmit: api => {
      const template = templates[Number(api.getData().template)];
      api.close();
      editor.insertContent(template.body ?? '');
    },
  });
}

// options for tinymce to pass to tinymce.init()
export function getTinymceBaseConfig(page: string): object {
  let plugins = 'accordion advlist anchor autolink autoresize table searchreplace code fullscreen insertdatetime charmap lists save image media link pagebreak codesample mention visualblocks visualchars emoticons preview';
  let toolbar1 = 'preview | undo redo | styles fontsize bold italic underline strikethrough | alignleft aligncenter alignright alignjustify | superscript subscript | bullist numlist outdent indent | forecolor backcolor | charmap emoticons adddate | codesample | link | sort-table';
  let removedMenuItems = 'newdocument, image, anchor';
  let fileMenuItems = 'preview | print';
  if (page === 'edit') {
    fileMenuItems = 'restoredraft | saveAndGoBack ' + fileMenuItems;
    plugins += ' autosave';
    // add Image button in toolbar
    toolbar1 = toolbar1.replace('link |', 'link image |');
    // let Image in menu
    removedMenuItems = 'newdocument, anchor';
  }

  const isDark = isDarkTheme();
  const templateEndpoint = (entity.type === EntityType.Experiment || entity.type === EntityType.Template)
    ? EntityType.Template
    : EntityType.ItemType;
  const entityToolbar = document.getElementById('entityToolbar') as HTMLElement;
  let isToolbarSticky = false;
  if (entityToolbar) {
    document.documentElement.style.setProperty('--toolbar-height', `${entityToolbar.offsetHeight ?? 0}px`);
    isToolbarSticky = true;
  }

  // prevent autoresize from collapsing an empty editor while allowing editors with content to shrink
  const bodyArea = document.getElementById('body_area') as HTMLTextAreaElement | null;
  const minHeight = page === 'edit' && !bodyArea?.value.trim() ? 500 : 100;
  const primaryColor = getComputedStyle(document.documentElement).getPropertyValue('--primary').trim();
  const watermark = page === 'edit' ? getEditorWatermark() : '';

  return {
    selector: '.mceditable',
    license_key: 'gpl',
    // content written in sysconfig (e.g. mass email) is displayed outside of this instance: keep absolute urls
    ...(page === 'sysconfig' ? { relative_urls: false, remove_script_host: false } : {}),
    table_default_styles: {
      'min-width':'25%',
    },
    // The table width is changed when manipulating columns, the size of other columns is maintained.
    table_column_resizing: 'resizetable',
    browser_spellcheck: true,
    // Webpack hides the script filename. Yarn extracts only the minified skin files.
    suffix: '.min',
    skin_url: isDark ? '/assets/tinymce_skins_dark' : '/assets/tinymce_skins',
    skin: isDark ? 'oxide-dark' : 'oxide',
    content_css: isDark ? ['/assets/tinymce_content_dark.min.css', '/assets/tinymce_content.min.css'] : ['/assets/tinymce_content.min.css'],
    // Prevent inserted images from overflowing the editor. See #5050.
    // Also make nested accordions readable in edit mode and left border toggle on click
    content_style: `
  :root { --accordion-primary: ${primaryColor}; }
  img { max-width: 100%; height: auto; }
  .mce-accordion {
    --accordion-border-tint: 100%;
    border: 0;
    border-inline-start: 3px solid color-mix(in srgb, var(--accordion-primary) var(--accordion-border-tint), transparent);
    padding-inline-start: 0.75rem;
    position: relative;
  }
  .mce-accordion::before {
    content: '';
    cursor: pointer;
    inset-block: 0;
    inset-inline-start: -3px;
    position: absolute;
    width: 10px;
    z-index: 1;
  }
  .mce-accordion > summary {
    cursor: pointer;
    font-weight: bold;
    padding-block: 0.25rem;
  }
  .mce-accordion .mce-accordion {
    --accordion-border-tint: 75%;
    margin-inline-start: 1rem;
  }
  .mce-accordion .mce-accordion .mce-accordion {
    --accordion-border-tint: 30%;
  }
  ${watermark ? `body { background-image: ${watermark}; background-repeat: repeat; }` : ''}
`,
    emoticons_database_url: 'assets/tinymce_emojis.js',
    // remove the "Upgrade" button
    promotion: false,
    autoresize_bottom_margin: 50,
    min_height: minHeight,
    // autoresize plugin will disallow manually resizing, but setting resize to true will make the scrollbar disappear
    //resize: true,
    plugins: plugins,
    pagebreak_split_block: true,
    pagebreak_separator: '<div class="page-break"></div>',
    toolbar1: toolbar1,
    // disable automatic h1 when using #
    text_patterns: false,
    removed_menuitems: removedMenuItems,
    image_caption: true,
    images_reuse_filename: false, // if set to true the src url gets a date appended
    images_upload_credentials: true,
    images_upload_handler: imagesUploadHandler,
    paste_data_images: Boolean(page === 'edit'),
    // use the preprocessing function on paste event to fix the bgcolor attribute from libreoffice into proper background-color style
    paste_preprocess: function(plugin, args) {
      args.content = args.content.replaceAll('bgcolor="', 'style="background-color:');
    },
    // also add it to Filter.php in Attr.AllowedClasses
    codesample_languages: [
      {text: 'Bash', value: 'bash'},
      {text: 'C', value: 'c'},
      {text: 'C++', value: 'cpp'},
      {text: 'CSS', value: 'css'},
      {text: 'Diff', value: 'diff'},
      {text: 'Fortran', value: 'fortran'},
      {text: 'Go', value: 'go'},
      {text: 'Igor', value: 'igor'},
      {text: 'Java', value: 'java'},
      {text: 'JavaScript', value: 'javascript'},
      {text: 'Json', value: 'json'},
      {text: 'Julia', value: 'julia'},
      {text: 'Latex', value: 'latex'},
      {text: 'Lua', value: 'lua'},
      {text: 'Makefile', value: 'makefile'},
      {text: 'Matlab', value: 'matlab'},
      {text: 'Perl', value: 'perl'},
      {text: 'PHP', value: 'php'},
      {text: 'Python', value: 'python'},
      {text: 'R', value: 'r'},
      {text: 'Ruby', value: 'ruby'},
      {text: 'Rust', value: 'rust'},
      {text: 'SQL', value: 'sql'},
      {text: 'Tcl', value: 'tcl'},
      {text: 'VHDL', value: 'vhdl'},
      {text: 'YAML', value: 'yaml'},
    ],
    codesample_global_prismjs: true,
    language: document.getElementById('user-prefs').dataset.lang,
    charmap_append: [
      [0x2640, 'female sign'],
      [0x2642, 'male sign'],
      [0x25A1, 'white square'],
      [0x2702, 'black scissors'],
      [0x21BB, 'clockwise open circle arrow'],
    ],
    height: '500',
    mentions: {
      // use # for autocompletion
      delimiter: ['#'],
      // get the source from json with get request
      source: function(query: string, process: (data) => void): void {
        query = escapeExtendedQuery(query);
        if (query.length < 1) {
          return;
        }
        // grab experiments and items
        const expjson = ApiC.getJson(EntityType.Experiment, { limit: 12, scope: 3, fastq: query });
        const itemjson = ApiC.getJson(EntityType.Item, { limit: 12, scope: 3, fastq: query });
        // and merge them into one
        Promise.all([expjson, itemjson]).then(values => {
          process(values[0].concat(values[1]));
        });
      },
      insert: function(selected): string {
        const endpoint = selected.type === 'items' ? 'items_links' : 'experiments_links';
        ApiC.post(`${entity.type}/${entity.id}/${endpoint}/${selected.id}`)
          .then(() => reloadElements(['linksDiv']));
        const category = selected.category_title ? `${selected.category_title} - `: '';
        const span = document.createElement('span');
        const link = document.createElement('a');
        const page = selected.type === EntityType.Item ? 'database.php' : 'experiments.php';
        link.setAttribute('href', `${page}?mode=view&id=${encodeURIComponent(selected.id)}`);
        link.textContent = `${category}${selected.title}`;
        span.append(link);
        return span.outerHTML;
      },
    },
    mobile: {
      plugins: [ 'autolink', 'image', 'link', 'lists', 'save', 'table', 'mention' ],
    },
    // use a custom function for the save button in toolbar
    save_onsavecallback: () => updateEntityBody(false),
    // keyboard shortcut to insert today's date at cursor in editor
    menu: {
      file: { title: 'File', items: fileMenuItems },
    },
    setup: (editor: Editor): void => {
      if (page === 'edit' && editor.id === 'body_area') enableTinyTexCompletion(editor);

      editor.ui.registry.addMenuItem('inserttemplate', {
        text: `${i18next.t('insert-template')}...`,
        icon: 'template',
        onAction: () => openTemplateDialog(editor, templateEndpoint),
      });

      // holds the timer setTimeout function
      let typingTimer;
      // Toggle an accordion when clicking its left border.
      editor.on('click', event => {
        const accordion = event.target as HTMLDetailsElement;
        if (accordion.matches('details.mce-accordion')) {
          accordion.open = !accordion.open;
        }
      });
      // use event SkinLoaded instead of init so we're sure skinNode is present
      editor.on('SkinLoaded', () => {
        // prevent skin.min.css from changing appearance of .mce-preview-body element
        const skinNode = document.querySelector('[rel=stylesheet][href$="/skin.min.css"]') as HTMLLinkElement;
        const skinCSS = skinNode.sheet;
        Array.from(skinCSS.cssRules).forEach((rule, index) => {
          if (rule instanceof CSSStyleRule) {
            const selectors = rule.selectorText.split(',');
            const modifiedSelectors = selectors.map((selector) => selector.trim() + ':not(.mce-preview-body *)').join(',');
            rule.selectorText = modifiedSelectors;
            skinCSS.deleteRule(index);
            skinCSS.insertRule(rule.cssText, index);
          }
        });
      });
      // set default line height to 1 (is 1.4 for some reason)
      editor.on('init', () => {
        // doing this will give focus to the editor, which is OK for entities but on admin page it's not wanted, so avoid it
        // init ends after the page is usable: do not take the focus from what the user already focused
        if (page !== 'admin' && page !== 'sysconfig') {
          editor.execCommand('lineheight', false, '1', { skip_focus: document.activeElement !== document.body });
        }
        // recalculate after the initial layout to avoid an oversized editor. See #7301.
        // a layout change must not move the focus into the editor
        if (page === 'edit' && editor.plugins.autoresize) {
          window.requestAnimationFrame(() => editor.execCommand('mceAutoResize', false, undefined, { skip_focus: true }));
        }
      });
      // Take over image pastes: when the clipboard also has html (e.g. "Copy Image" in a browser), tinymce
      // would insert the remote url (blocked by CSP, so a broken image) instead of the image data
      editor.on('paste', (event: ClipboardEvent) => {
        const images = page === 'edit' ? getClipboardImages(event.clipboardData) : [];
        if (images.length === 0) {
          return;
        }
        event.preventDefault();
        images.forEach(image => {
          const name = getPastedImageName(image.type);
          uploadFileToEntity(image, name).then(url => {
            editor.insertContent(`<img src="${url}" alt="${name}" />`);
            updateEntityBody();
          });
        });
      });
      // Hook into the blur event - Finalize potential changes to images if user clicks outside of editor
      editor.on('blur', () => {
        // this will trigger the images_upload_handler event hook defined further above
        editor.uploadImages();
      });
      // Hook into the SelectionChange event - This is to make sure we reset our control variable correctly
      editor.on('SelectionChange', () => {
        // Check if the user has selected an image
        if (editor.selection.getNode().tagName === 'IMG') {
          tinymceEditImage.selected = true;
          // Save all the details needed for replacing upload
          // Then check for and get those details when you are handling file uploads
          const selectedImage = (editor.selection.getNode() as HTMLImageElement);
          const searchParams = new URL(selectedImage.src).searchParams;
          // Get all the uploads from that entity
          ApiC.getJson(`${entity.type}/${entity.id}/${Model.Upload}`).then(json => {
            // Now find the one corresponding to the image selected in the body
            const upload = json.find(upload => upload.long_name === searchParams.get('f'));
            if (!upload) {
              return;
            }
            // Get id and filename (real_name) from this
            // this allows us to know which corresponding upload is selected so we can replace it if needed (after a crop for instance)
            tinymceEditImage.uploadId = upload.id;
            tinymceEditImage.filename = upload.real_name;
          });
        } else if (tinymceEditImage.selected === true) {
          // delay reset a bit so that images_upload_handler gets called first and can finish
          setTimeout(() => {
            tinymceEditImage.reset();
          }, 50);
        }
      });
      editor.on('GetContent', (e) => {
        // prevent tables width from being set to "auto" and cause pdf export issues (see #5601)
        e.content = e.content.replace(/(<table[^>]*?)\sstyle="[^"]*?width\s*:\s*auto;?[^"]*?"([^>]*?>)/gi, '$1$2');
        // fix internal links on pasting with shortcut (&amp; → &). see #6291
        e.content = e.content.replace(/href="([^"]*\.php\?mode=(?:view|edit)[^"]*?)&amp;([^"]*?)"/g, 'href="$1&$2"');
      });

      // floppy disk icon from COLLECTION: Zest Interface Icons LICENSE: MIT License AUTHOR: zest
      editor.ui.registry.addIcon('customSave', '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path fill-rule="evenodd" clip-rule="evenodd" d="M4 5a1 1 0 0 1 1-1h2v3a1 1 0 0 0 1 1h7a1 1 0 0 0 1-1V4h.172a1 1 0 0 1 .707.293l2.828 2.828a1 1 0 0 1 .293.707V19a1 1 0 0 1-1 1h-1v-7a1 1 0 0 0-1-1H7a1 1 0 0 0-1 1v7H5a1 1 0 0 1-1-1V5Zm4 15h8v-6H8v6Zm6-16H9v2h5V4ZM5 2a3 3 0 0 0-3 3v14a3 3 0 0 0 3 3h14a3 3 0 0 0 3-3V7.828a3 3 0 0 0-.879-2.12l-2.828-2.83A3 3 0 0 0 16.172 2H5Z" /></svg>'), // eslint-disable-line

      // add date+time button
      editor.ui.registry.addButton('adddate', {
        icon: 'insert-time',
        tooltip: 'Insert timestamp',
        onAction: function() {
          editor.insertContent(`${getDatetime()} `);
        },
      });
      // save and go back button for toolbar, inside "File" menu.
      editor.ui.registry.addMenuItem('saveAndGoBack', {
        text: i18next.t('save-and-go-back'),
        icon: 'customSave',
        onAction: () => {
          const btn = document.querySelector('[data-action="update-entity-body"][data-redirect="view"]') as HTMLButtonElement;
          // eslint-disable-next-line @typescript-eslint/no-unused-expressions
          btn ? btn.click() : editor.execCommand('mceSave');
        },
      });
      // some shortcuts
      editor.addShortcut('ctrl+shift+d', 'add date/time at cursor', addDatetimeOnCursor);
      editor.addShortcut('ctrl+=', 'subscript', () => editor.execCommand('subscript'));
      editor.addShortcut('ctrl+shift+=', 'superscript', () => editor.execCommand('superscript'));

      // on edit page there is an autosave triggered
      if (page === 'edit') {
        editor.on('keydown', () => clearTimeout(typingTimer));
        editor.on('keyup', () => {
          clearTimeout(typingTimer);
          typingTimer = setTimeout(doneTyping, doneTypingInterval);
        });
      }

      // sort down icon from COLLECTION: Dazzle Line Icons LICENSE: CC Attribution License AUTHOR: Dazzle UI
      editor.ui.registry.addIcon('sort-amount-down-alt', '<svg width="24" height="24" viewBox="0 0 24 24" fill="none" xmlns="http://www.w3.org/2000/svg"><path d="M13 12h8m-8-4h8m-8 8h8M6 7v10m0 0-3-3m3 3 3-3" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round"/></svg>'), // eslint-disable-line
      // add toggle button for table sorting
      editor.ui.registry.addToggleButton('sort-table', {
        icon: 'sort-amount-down-alt',
        tooltip: 'sortable table',
        onAction: api => {
          const table = editor.selection.getNode().closest('table');
          if (table) {
            if (api.isActive()) {
              // unset sortable
              delete table.dataset.tableSort;
              api.setActive(false);
            } else {
              // show alert if table is not sortable
              if (!isSortable(table, true)) {
                editor.focus();
                return;
              }
              // set sortable
              table.dataset.tableSort = 'true';
              // here the top row could be reformatted automatically td -> th
              api.setActive(true);
            }
            editor.undoManager.add();
          }
          editor.focus();
        },
        onSetup: api => {
          // button is enabled only if table is selected
          // button is active (highlighted) only if table is set sortable
          api.setEnabled(false);

          const callback = event => {
            const table = event.element.closest('table');
            if (!table) {
              api.setEnabled(false);
              api.setActive(false);
              return;
            }

            // table is selected, enable button
            api.setEnabled(true);
            if (table.dataset.tableSort === 'true') {
              // table is set sortable, highlight button
              api.setActive(true);
              return;
            }
            api.setActive(false);
          };

          editor.on('NodeChange', callback);

          return () => {
            editor.off('NodeChange', callback);
          };
        },
      });
    },
    style_formats_merge: true,
    style_formats: [
      {
        title: 'Image Left',
        selector: 'img',
        styles: {
          'float': 'left',
          'margin': '0 10px 0 10px',
        },
      }, {
        title: 'Image Right',
        selector: 'img',
        styles: {
          'float': 'right',
          'margin': '0 0 10px 10px',
        },
      },
    ],
    toolbar_sticky: isToolbarSticky,
    toolbar_sticky_offset: isToolbarSticky ? ((document.querySelector<HTMLElement>('.sticky-navbar')?.offsetHeight ?? 0) + (entityToolbar?.offsetHeight ?? 0)) : 0,
    // render MathJax for TinyMCE preview
    init_instance_callback: (editor) => {
      editor.on('ExecCommand', (e) => {
        if (e.command == 'mcePreview') {
          // declaration as iFrame element required to avoid errors with getting srcdoc property
          const iframe = (document.querySelector('iframe.tox-dialog__iframe') as HTMLIFrameElement);
          if (iframe) {
            iframe.onload = async () => {
              const tinyDiv = document.createElement('div');
              tinyDiv.setAttribute('class', 'mce-content-body mce-preview-body');
              Array.from(iframe.contentDocument.body.childNodes).forEach((node) => {
                tinyDiv.append(node);
              });
              // iframe replaced with div element because MathJax otherwise doesn't render menus properly; see #5295
              iframe.replaceWith(tinyDiv);
              await MathJax.typesetPromise().catch(error => console.error(error));
            };
          }
        }
      });
    },
  };
}
