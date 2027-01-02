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

export function texInsertion(command: string): { text: string; caret: number } {
  const marker = command.indexOf('|');
  const text = command.replaceAll('|', '') + (marker === -1 ? ' ' : '');
  return { text, caret: marker === -1 ? text.length : marker };
}

export function inTexFormula(text: string, markdown: boolean): boolean {
  let code = '';
  let closing = '';
  for (const line of markdown ? text.split('\n') : [text]) {
    closing = '';
    for (const [token] of line.matchAll(/`+|\\.|\${1,2}/g)) {
      if (code) {
        if (token === code) code = '';
      } else if (closing) {
        if (token === closing) closing = '';
      } else if (markdown && token.startsWith('`')) {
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
