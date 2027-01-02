/**
 * @license AGPL-3.0
 * @package elabftw
 */
import type { Marked, Token } from 'marked';
import { inTexFormula, isTexTrigger, texInsertion, texLabel, texSuggestions } from './texCompletion';

// Include the unfinished command so the last block always contains the caret.
// Let the preview lexer handle fences, containers and standalone display delimiters.
// Return undefined outside math, or whether the insertion may span several lines.
function mathContext(markdown: Marked, before: string, value: string): { multiline: boolean } | undefined {
  const lexer = new markdown.Lexer({ ...markdown.defaults });
  const block = lexer.blockTokens(before).at(-1);
  // A header only becomes a table once Marked sees the separator below the caret.
  if (block?.type === 'paragraph' && block.raw.includes('|')) {
    const next = value.indexOf('\n', before.length);
    if (next !== -1) {
      const end = value.indexOf('\n', next + 1);
      const header = block.raw + value.slice(before.length, end === -1 ? undefined : end);
      if (lexer.blockTokens(header).at(-1)?.type === 'table') {
        return inTexFormula(block.raw, 'table') ? { multiline: false } : undefined;
      }
    }
  }
  if (!inMathBlock(block)) return undefined;
  // A line break would end a table row or heading, and leave a quote or list without its prefix.
  return { multiline: block.type === 'paragraph' || block.type === 'displayMath' };
}

function inMathBlock(block: Token | undefined): boolean {
  if (!block) return false;
  if (block.type === 'list') return inMathBlock(block.items.at(-1)?.tokens.at(-1));
  if (block.type === 'blockquote') return inMathBlock(block.tokens.at(-1));
  if (block.type === 'displayMath' || block.type === 'table') return inTexFormula(block.raw, block.type);
  if (!['paragraph', 'text', 'heading'].includes(block.type)) return false;

  return inTexFormula(block.raw, 'markdown');
}

// Measure with the textarea's own wrapping and font metrics. Counting
// characters is inaccurate for tabs, proportional fonts and mixed scripts.
function positionMenu(menu: HTMLElement, textarea: HTMLTextAreaElement, before: string): void {
  const mirror = document.createElement('div');
  const style = getComputedStyle(textarea);
  Object.assign(mirror.style, {
    position: 'fixed', visibility: 'hidden', whiteSpace: 'pre-wrap', overflowWrap: 'break-word',
    font: style.font, lineHeight: style.lineHeight, letterSpacing: style.letterSpacing,
    tabSize: style.tabSize, padding: style.padding, boxSizing: 'border-box', width: textarea.clientWidth + 'px',
  });
  mirror.textContent = before;
  const caret = document.createElement('span');
  caret.textContent = '\u200b';
  mirror.append(caret);
  document.body.append(mirror);
  const rect = textarea.getBoundingClientRect();
  const x = rect.left + textarea.clientLeft + caret.offsetLeft - textarea.scrollLeft;
  const y = rect.top + textarea.clientTop + caret.offsetTop - textarea.scrollTop;
  const bottom = y + caret.offsetHeight + 4;
  mirror.remove();
  menu.style.left = Math.max(0, Math.min(x, window.innerWidth - menu.offsetWidth)) + 'px';
  menu.style.top = (bottom + menu.offsetHeight < window.innerHeight ? bottom : Math.max(0, y - menu.offsetHeight)) + 'px';
}

export function enableMarkdownTexCompletion(
  textarea: HTMLTextAreaElement,
  markdown: Marked,
  insert: (start: number, end: number, text: string, caret: number) => void,
): void {
  const menu = document.createElement('ul');
  menu.className = 'elab-autocomplete';
  menu.id = 'markdown-tex-completion';
  menu.dataset.cy = 'tex-completion';
  menu.style.position = 'fixed';
  menu.setAttribute('role', 'listbox');
  menu.setAttribute('aria-label', 'TeX');
  let start = 0;
  let end = 0;
  let active = 0;
  let matches: string[] = [];
  let multiline = false;
  let scrollTop = 0;

  function onScroll(event: Event): void {
    // Typing can queue a scroll event before we measure the caret.
    if (event.target !== textarea || textarea.scrollTop !== scrollTop) close();
  }

  function close(): void {
    menu.remove();
    textarea.removeAttribute('aria-controls');
    textarea.removeAttribute('aria-activedescendant');
    window.removeEventListener('scroll', onScroll, true);
    window.removeEventListener('resize', close);
  }

  function highlight(index: number): void {
    active = (index + matches.length) % matches.length;
    Array.from(menu.children).forEach((option, i) => option.setAttribute('aria-selected', String(i === active)));
    textarea.setAttribute('aria-activedescendant', menu.children[active].id);
  }

  function choose(index: number): void {
    close();
    const { text, caret } = texInsertion(matches[index], multiline);
    insert(start, end, text, caret);
  }

  textarea.addEventListener('input', (event: InputEvent) => {
    close();
    if (event.isComposing || !event.data || textarea.selectionStart !== textarea.selectionEnd) return;
    end = textarea.selectionStart;
    const before = textarea.value.slice(0, end);
    const query = /\\([a-zA-Z]+)$/.exec(before)?.[1];
    if (!query) return;
    start = end - query.length;
    if (!isTexTrigger(before.slice(0, start - 1))) return;
    matches = texSuggestions(query);
    if (!matches.length) return;
    const context = mathContext(markdown, before, textarea.value);
    if (!context) return;
    multiline = context.multiline;

    menu.replaceChildren(...matches.map((command, index) => {
      const option = document.createElement('li');
      option.className = 'elab-autocomplete-option';
      option.id = menu.id + '-' + index;
      option.setAttribute('role', 'option');
      option.textContent = texLabel(command);
      option.addEventListener('mousedown', event => {
        if (event.button !== 0) return;
        event.preventDefault();
        choose(index);
      });
      return option;
    }));
    document.body.append(menu);
    textarea.setAttribute('aria-controls', menu.id);
    highlight(0);
    scrollTop = textarea.scrollTop;
    positionMenu(menu, textarea, before);
    window.addEventListener('scroll', onScroll, true);
    window.addEventListener('resize', close);
  });

  textarea.addEventListener('blur', close);
  textarea.addEventListener('compositionstart', close);
  textarea.addEventListener('selectionchange', () => {
    if (textarea.selectionStart !== end || textarea.selectionEnd !== end) close();
  });
  textarea.addEventListener('keydown', event => {
    if (!menu.isConnected || event.isComposing || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
    switch (event.key) {
    case 'ArrowDown': highlight(active + 1); break;
    case 'ArrowUp': highlight(active - 1); break;
    case 'Escape': close(); break;
    case 'Enter':
    case 'Tab':
      choose(active);
      break;
    default: return;
    }
    event.preventDefault();
    event.stopPropagation();
  });
}
