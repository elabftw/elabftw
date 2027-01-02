/**
 * @license AGPL-3.0
 * @package elabftw
 */
import type { Marked, Token } from 'marked';

// A vertical bar marks the insertion point for commands with arguments.
const commands = [
  'frac{|}{}', 'sqrt{|}', 'sum_{|}^{}', 'prod_{|}^{}', 'int_{|}^{}', 'lim_{|}', 'binom{|}{}',
  'alpha', 'beta', 'gamma', 'delta', 'epsilon', 'zeta', 'eta', 'theta', 'iota', 'kappa',
  'lambda', 'mu', 'nu', 'xi', 'pi', 'rho', 'sigma', 'tau', 'upsilon', 'phi', 'chi', 'psi', 'omega',
  'Gamma', 'Delta', 'Theta', 'Lambda', 'Xi', 'Pi', 'Sigma', 'Upsilon', 'Phi', 'Psi', 'Omega',
  'sin', 'cos', 'tan', 'log', 'ln', 'exp', 'times', 'cdot', 'div', 'pm', 'leq', 'geq',
  'neq', 'approx', 'equiv', 'infty', 'partial', 'nabla', 'in', 'notin', 'subset', 'to',
  'rightarrow', 'Rightarrow', 'leftarrow', 'Leftarrow', 'leftrightarrow', 'ldots', 'cdots',
  'vec{|}', 'hat{|}', 'bar{|}', 'dot{|}', 'ddot{|}', 'text{|}', 'mathrm{|}', 'mathbb{|}', 'ce{|}',
  ...['align', 'cases', 'matrix', 'pmatrix', 'bmatrix'].map(env => 'begin{' + env + '}\n|\n\\end{' + env + '}'),
];

// Include the unfinished command so the last block always contains the caret.
// Let the preview lexer handle fences, containers and standalone display delimiters.
function inMath(markdown: Marked, before: string): boolean {
  const lexer = new markdown.Lexer({ ...markdown.defaults });
  return inMathBlock(lexer.blockTokens(before).at(-1));
}

function inMathBlock(block: Token | undefined): boolean {
  if (!block) return false;
  if (block.type === 'list') return inMathBlock(block.items.at(-1)?.tokens.at(-1));
  if (block.type === 'blockquote') return inMathBlock(block.tokens.at(-1));
  if (block.type === 'displayMath') return true;
  if (!['paragraph', 'text', 'heading'].includes(block.type)) return false;

  // MathJax also accepts same-line display formulas. Only a standalone
  // opener above can carry display math onto the next line.
  let code = '';
  let closing = '';
  for (const line of block.raw.split('\n')) {
    closing = '';
    for (const [token] of line.matchAll(/`+|\\.|\${1,2}/g)) {
      if (code) {
        if (token === code) code = '';
      } else if (closing) {
        if (token === closing) closing = '';
      } else if (token.startsWith('`')) {
        code = token;
      } else if (token === '$' || token === '$$') {
        closing = token;
      } else if (token === '\\(' || token === '\\[') {
        closing = token === '\\(' ? '\\)' : '\\]';
      }
    }
  }
  return Boolean(closing);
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
    const command = matches[index];
    const marker = command.indexOf('|');
    const replacement = command.replaceAll('|', '') + (marker === -1 ? ' ' : '');
    insert(start, end, replacement, marker === -1 ? replacement.length : marker);
  }

  textarea.addEventListener('input', (event: InputEvent) => {
    close();
    if (event.isComposing || !event.data || textarea.selectionStart !== textarea.selectionEnd) return;
    end = textarea.selectionStart;
    const before = textarea.value.slice(0, end);
    const query = /\\([a-zA-Z]+)$/.exec(before)?.[1];
    if (!query || commands.includes(query)) return;
    start = end - query.length;
    // Pairs of backslashes are TeX row breaks. Only an odd run starts a command.
    let runStart = start - 1;
    while (before[runStart - 1] === '\\') runStart--;
    if ((start - runStart) % 2 === 0) return;
    matches = commands.filter(command => command.startsWith(query)).slice(0, 6);
    if (!matches.length || !inMath(markdown, before)) return;

    menu.replaceChildren(...matches.map((command, index) => {
      const option = document.createElement('li');
      option.className = 'elab-autocomplete-option';
      option.id = menu.id + '-' + index;
      option.setAttribute('role', 'option');
      option.textContent = '\\' + command.split('\n')[0].replaceAll('|', '');
      option.addEventListener('mousedown', event => {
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
