/**
 * @license AGPL-3.0
 * @package elabftw
 */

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

// Track open delimiters up to the command. Ignore escaped dollars, inline
// code and fenced blocks, where examples should stay literal.
function inMath(text: string): boolean {
  let fence = '';
  let fenceDepth = 0;
  let code = '';
  let closing = '';
  for (const line of text.split('\n')) {
    if (closing === '$') closing = '';
    // Fences may start inside nested blockquotes and list items.
    let content = line;
    let depth = 0;
    let prefix: RegExpExecArray | null;
    while ((prefix = /^ {0,3}(>|(?:[-+*]|\d{1,9}[.)])[ \t])[ \t]?/.exec(content))) {
      if (prefix[1] === '>') depth++;
      content = content.slice(prefix[0].length);
    }
    if (depth < fenceDepth) fence = '';
    const marker = /^ {0,3}(`{3,}|~{3,})/.exec(content)?.[1];
    if (fence) {
      if (depth === fenceDepth && marker?.startsWith(fence) && content.trim() === marker) fence = '';
      continue;
    }
    if (marker) {
      fence = marker;
      fenceDepth = depth;
      closing = code = '';
      continue;
    }
    if (!line.trim()) {
      code = '';
      if (closing === '\\)') closing = '';
    }
    for (const [token] of line.matchAll(/`+|\\.|\\$|\${1,2}/g)) {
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

export function enableMarkdownTexCompletion(textarea: HTMLTextAreaElement): void {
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
  let acceptedWithTab = false;

  function close(): void {
    menu.remove();
    textarea.removeAttribute('aria-controls');
    textarea.removeAttribute('aria-activedescendant');
    window.removeEventListener('scroll', close, true);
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
    textarea.setSelectionRange(start, end);
    // Preserve the browser undo history when native replacement is supported.
    if (!document.execCommand('insertText', false, replacement)) {
      textarea.setRangeText(replacement, start, end, 'end');
      textarea.dispatchEvent(new Event('input', { bubbles: true }));
    }
    if (marker !== -1) textarea.setSelectionRange(start + marker, start + marker);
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
    if (!matches.length || !inMath(before.slice(0, start - 1))) return;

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
    positionMenu(menu, textarea, before);
    window.addEventListener('scroll', close, true);
    window.addEventListener('resize', close);
  });

  textarea.addEventListener('blur', () => {
    acceptedWithTab = false;
    close();
  });
  textarea.addEventListener('compositionstart', close);
  textarea.addEventListener('selectionchange', () => {
    if (textarea.selectionStart !== end || textarea.selectionEnd !== end) close();
  });
  // Handle only menu keys, before the Markdown editor handles indentation.
  textarea.addEventListener('keydown', event => {
    if (!menu.isConnected || event.isComposing || event.ctrlKey || event.metaKey || event.altKey || event.shiftKey) return;
    switch (event.key) {
    case 'ArrowDown': highlight(active + 1); break;
    case 'ArrowUp': highlight(active - 1); break;
    case 'Escape': close(); break;
    case 'Enter':
    case 'Tab':
      acceptedWithTab = event.key === 'Tab';
      choose(active);
      break;
    default: return;
    }
    event.preventDefault();
    event.stopImmediatePropagation();
  }, true);
  // The Markdown editor also handles Tab on keyup and moves the caret to the end.
  textarea.addEventListener('keyup', event => {
    if (event.key === 'Tab' && acceptedWithTab) {
      acceptedWithTab = false;
      event.stopImmediatePropagation();
    }
  }, true);
}
