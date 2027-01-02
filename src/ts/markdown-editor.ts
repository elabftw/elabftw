/**
 * @license AGPL-3.0
 * @package elabftw
 */
import DOMPurify from 'dompurify';
import { Marked } from 'marked';
import type { MathJaxObject } from '@mathjax/src/js/components/startup.js';
import { enableMarkdownTexCompletion } from './markdownTexCompletion';
import { displayMathExtension } from './markedDisplayMath';

declare const MathJax: MathJaxObject;

function replace(textarea: HTMLTextAreaElement, start: number, end: number, text: string, selectFrom = 0, selectTo = text.length): void {
  textarea.focus();
  textarea.setSelectionRange(start, end);
  // Unlike setRangeText, insertText participates in the browser's undo history.
  if (!document.execCommand?.('insertText', false, text)) {
    textarea.setRangeText(text, start, end);
    textarea.dispatchEvent(new Event('input', { bubbles: true }));
  }
  textarea.setSelectionRange(start + selectFrom, start + selectTo);
}

function wrap(textarea: HTMLTextAreaElement, left: string, right = left): void {
  const { value, selectionStart: start, selectionEnd: end } = textarea;
  const text = value.slice(start, end);
  // Accept both the inner selection left by the toolbar and a manually selected span.
  if (value.slice(0, start).endsWith(left) && value.startsWith(right, end)) {
    replace(textarea, start - left.length, end + right.length, text);
  } else if (text.length >= left.length + right.length && text.startsWith(left) && text.endsWith(right)) {
    replace(textarea, start, end, text.slice(left.length, -right.length));
  } else {
    replace(textarea, start, end, left + text + right, left.length, left.length + text.length);
  }
}

function prefixLines(textarea: HTMLTextAreaElement, prefix: (index: number) => string): void {
  const { value, selectionStart, selectionEnd } = textarea;
  const start = value.slice(0, selectionStart).lastIndexOf('\n') + 1;
  // A selection ending at the start of the next line excludes that line.
  const last = selectionEnd > selectionStart && value[selectionEnd - 1] === '\n' ? selectionEnd - 1 : selectionEnd;
  const newline = value.indexOf('\n', last);
  const end = newline === -1 ? value.length : newline;
  const lines = value.slice(start, end).split('\n');
  const remove = lines.every((line, i) => line.startsWith(prefix(i)));
  const text = lines.map((line, i) => remove ? line.slice(prefix(i).length) : prefix(i) + line).join('\n');
  if (selectionStart === selectionEnd) {
    const caret = Math.max(0, selectionStart - start + (remove ? -1 : 1) * prefix(0).length);
    replace(textarea, start, end, text, caret, caret);
  } else {
    replace(textarea, start, end, text);
  }
}

function insertLink(textarea: HTMLTextAreaElement, button: HTMLButtonElement): void {
  const url = window.prompt(button.title, 'https://')?.trim();
  textarea.focus();
  if (!url || !/^(?:https?:\/\/|\/\/|mailto:)[^\s<>]+$/i.test(url)) return;
  const { value, selectionStart: start, selectionEnd: end } = textarea;
  const label = value.slice(start, end).replace(/[\\[\]]/g, char => '\\' + char);
  const opening = button.dataset.markdown === 'image' ? '![' : '[';
  const destination = url.replaceAll('(', '%28').replaceAll(')', '%29');
  replace(textarea, start, end, opening + label + '](' + destination + ')', opening.length, opening.length + label.length);
}

export function initMarkdownToolbar(textarea: HTMLTextAreaElement): void {
  const toolbar = document.getElementById('markdownToolbar');
  const preview = document.getElementById('markdownPreview');
  const toggle = toolbar.querySelector<HTMLButtonElement>('[aria-controls="markdownPreview"]');
  const buttons = toolbar.querySelectorAll<HTMLButtonElement>('[data-markdown]');
  const markdown = new Marked(displayMathExtension);
  enableMarkdownTexCompletion(textarea, markdown, (start, end, text, caret) => {
    replace(textarea, start, end, text, caret, caret);
  });
  toolbar.hidden = false;

  buttons.forEach(button => button.addEventListener('click', () => {
    switch (button.dataset.markdown) {
    case 'bold': return wrap(textarea, '**');
    case 'italic': return wrap(textarea, '_');
    case 'heading': return prefixLines(textarea, () => '### ');
    case 'link':
    case 'image': return insertLink(textarea, button);
    case 'list': return prefixLines(textarea, () => '- ');
    case 'ordered': return prefixLines(textarea, i => String(i + 1) + '. ');
    case 'quote': return prefixLines(textarea, () => '> ');
    case 'code':
      if (textarea.value.slice(textarea.selectionStart, textarea.selectionEnd).includes('\n')) {
        return wrap(textarea, '```\n', '\n```');
      }
      return wrap(textarea, '`');
    }
  }));

  toggle.addEventListener('click', () => {
    const show = preview.hidden;
    toggle.setAttribute('aria-pressed', String(show));
    toggle.classList.toggle('active', show);
    buttons.forEach(button => button.disabled = show);
    textarea.hidden = show;
    preview.hidden = !show;
    if (show) {
      preview.innerHTML = DOMPurify.sanitize(markdown.parse(textarea.value, { async: false }));
      void MathJax.typesetPromise([preview]).catch(error => console.error('Markdown preview MathJax error:', error));
    } else {
      MathJax.typesetClear([preview]);
      preview.replaceChildren();
      textarea.focus();
    }
  });
}
