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
  // aligned, unlike align, is also valid after other content in a formula.
  ...['aligned', 'cases', 'matrix', 'pmatrix', 'bmatrix'].map(env => 'begin{' + env + '}\n|\n\\end{' + env + '}'),
];

// The trigger itself is outside the prefix. Pairs of backslashes are TeX row breaks.
export function isTexTrigger(before: string): boolean {
  let index = before.length;
  while (before[index - 1] === '\\') index--;
  return (before.length - index) % 2 === 0;
}

export function texSuggestions(query: string): string[] {
  if (!query || commands.includes(query)) return [];
  return commands.filter(command => command.startsWith(query)).slice(0, 6);
}

export function texLabel(command: string): string {
  return '\\' + command.split('\n')[0].replaceAll('|', '');
}

export function texInsertion(command: string, multiline: boolean): { text: string; caret: number } {
  if (!multiline) command = command.replaceAll('\n', '');
  const marker = command.indexOf('|');
  const text = command.replaceAll('|', '') + (marker === -1 ? ' ' : '');
  return { text, caret: marker === -1 ? text.length : marker };
}

export function inTexFormula(text: string, context: 'markdown' | 'displayMath' | 'table' | 'html'): boolean {
  let code = '';
  let closing = '';
  // The display renderer escapes the entire block without parsing inline Markdown.
  const inlineMarkdown = context === 'markdown' || context === 'table';
  // Markdown unescapes \\( to \(, which MathJax then reads as a delimiter. A single \( is only a literal parenthesis.
  const escape = inlineMarkdown ? '\\\\' : '\\';
  const environments: string[] = [];
  for (const token of text.matchAll(/<\/?code(?:\s[^<>]*)?>|`+|\\(begin|end)\{([^{}\n]+)\}|\\\\[()[\]]|\\.|\${1,2}|\||\n/gi)) {
    const [value, action, name] = token;
    if (context === 'table' && (value === '|' || value === '\n')) {
      code = closing = '';
      environments.length = 0;
    } else if (code) {
      if (code === 'html' ? value.startsWith('</') : value === code) code = '';
    } else if (inlineMarkdown && value.startsWith('<')) {
      closing = '';
      environments.length = 0;
      if (!value.startsWith('</')) code = 'html';
    } else if (inlineMarkdown && value.startsWith('`')) {
      code = value;
    } else if (closing) {
      if (action === 'begin') {
        environments.push(name);
      } else if (action === 'end' && environments.at(-1) === name) {
        environments.pop();
      } else if (value === closing) {
        closing = '';
        environments.length = 0;
      } else if (value === '\n' && context !== 'html' && !environments.length) {
        // A single Marked block can contain several MathJax formulas.
        const display = context === 'displayMath' && (closing === '$$' || closing === '\\]');
        if (!display) closing = '';
      }
    } else if (value === '$' || value === '$$') {
      closing = value;
    } else if (value === escape + '(' || value === escape + '[') {
      closing = escape + (value.endsWith('(') ? ')' : ']');
    }
  }
  return !code && Boolean(closing);
}
