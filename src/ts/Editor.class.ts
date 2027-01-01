/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import $ from 'jquery';
import tinymce from 'tinymce/tinymce';
import { getEditorWatermark, getTinymceBaseConfig } from './tinymce';
import DOMPurify from 'dompurify';
import { Marked } from 'marked';
import type { MathJaxObject } from '@mathjax/src/js/components/startup.js';
import { Target } from './interfaces';
import type { Entity } from './interfaces';
import { ApiC } from './api';
import { displayMathExtension } from './markedDisplayMath';
declare const MathJax: MathJaxObject;

const markdown = new Marked(displayMathExtension);

interface EditorInterface {
  type: string;
  typeAsInt: number;
  init(page: string): void;
  getContent(): string;
  setContent(content: string): void;
  switch(entity: Entity): Promise<Response>;
  replaceContent(content: string): void;
}

class Editor {
  type: string;
  typeAsInt: number;
  switch(entity: Entity): Promise<Response> {
    const params = {};
    params[Target.ContentType] = this.type === 'tiny' ? 2 : 1;
    return ApiC.patch(`${entity.type}/${entity.id}`, params);
  }
}

class TinyEditor extends Editor implements EditorInterface {
  constructor() {
    super();
    this.type = 'tiny';
    this.typeAsInt = 1;
  }
  init(page: string = 'edit'): void {
    tinymce.init(getTinymceBaseConfig(page));
  }
  getContent(): string {
    return tinymce.activeEditor.getContent();
  }
  setContent(content: string): void {
    tinymce.get(0).insertContent(content);
  }
  replaceContent(content: string): void {
    tinymce.get(0).setContent(content);
  }
}

export class MdEditor extends Editor implements EditorInterface {
  constructor() {
    super();
    this.type = 'md';
    this.typeAsInt = 2;
  }
  init(): void {
    const watermark = getEditorWatermark();
    if (watermark) {
      const textarea = document.getElementById('body_area') as HTMLTextAreaElement;
      textarea.style.backgroundImage = watermark;
      textarea.style.backgroundRepeat = 'repeat';
    }
    /* eslint-disable-next-line */
    ($('.markdown-textarea') as any).markdown({
      onPreview: ed => {
        const html = DOMPurify.sanitize(markdown.parse(ed.$textarea.val() as string) as string);

        window.setTimeout(() => {
          void MathJax.typesetPromise().catch(error => {
            console.error('Markdown preview MathJax error:', error);
          });
        }, 0);

        return html;
      },
    });
  }
  getContent(): string {
    return (document.getElementById('body_area') as HTMLTextAreaElement).value;
  }
  setContent(content: string): void {
    const cursorPosition = $('#body_area').prop('selectionStart');
    const oldcontent = ($('#body_area').val() as string);
    const before = oldcontent.substring(0, cursorPosition);
    const after = oldcontent.substring(cursorPosition);
    $('#body_area').val(before + content + after);
  }
  replaceContent(content: string): void {
    $('#body_area').val(content);
  }
}

export function getEditor(): EditorInterface {
  if (document.getElementById('entityBodyEditorDiv')) {
    return document.getElementById('entityBodyEditorDiv').dataset.contentType === '2' ? new MdEditor() : new TinyEditor();
  }
  return new TinyEditor();
}

function stepHref(entityId: number, stepId: number): string {
  return `?mode=view&id=${entityId}&highlightstep=${stepId}#step_view_${stepId}`;
}

export function stepLink(entityId: number, stepId: number, title: string, isMarkdown: boolean): string {
  const href = stepHref(entityId, stepId);
  if (isMarkdown) {
    const label = title.replace(/[\\[\]<>`*_]/g, char => '\\' + char);
    return `[${label}](${href})`;
  }
  const link = document.createElement('a');
  link.setAttribute('href', href);
  link.textContent = title;
  return link.outerHTML;
}

// Preserve custom labels and edits made while the step was saving.
export function renameStepLinks(entityId: number, stepId: number, previous: string, title: string): void {
  if (previous === title || !document.getElementById('entityBodyEditorDiv')) return;
  const href = stepHref(entityId, stepId);
  const editor = getEditor();
  if (editor.type === 'md') {
    const content = editor.getContent();
    const replacement = stepLink(entityId, stepId, title, true);
    // Older versions inserted Markdown labels without escaping them.
    const originals = new Set([stepLink(entityId, stepId, previous, true), `[${previous}](${href})`]);
    let updated = content;
    for (const original of originals) {
      updated = updated.replaceAll(original, (match, offset) => updated[offset - 1] === '!' ? match : replacement);
    }
    if (updated !== content) editor.replaceContent(updated);
    return;
  }

  const tiny = tinymce.get('body_area');
  if (!tiny?.getBody()) return;
  const target = new URL(href, window.location.href).href;
  const links = Array.from(tiny.getBody().querySelectorAll<HTMLAnchorElement>('a[href*="highlightstep="]'))
    .filter(link => link.textContent === previous && (link.getAttribute('href') === href || link.href === target));
  if (!links.length) return;
  tiny.undoManager.transact(() => {
    links.forEach(link => link.textContent = title);
  });
}
