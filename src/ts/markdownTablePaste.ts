/**
 * @license AGPL-3.0
 * @package elabftw
 */

// Spreadsheet applications quote cells containing tabs, line breaks or quotes.
// If a quoted field is incomplete, leave the clipboard to the browser.
function parseRows(text: string): string[][] | null {
  const rows: string[][] = [];
  let row: string[] = [];
  let cell = '';
  let quoted = false;
  const input = text.replace(/\r\n?/g, '\n').replace(/\n$/, '');
  for (let i = 0; i < input.length; i++) {
    const char = input[i];
    if (quoted) {
      if (char !== '"') {
        cell += char;
      } else if (input[i + 1] === '"') {
        cell += '"';
        i++;
      } else if (i + 1 === input.length || input[i + 1] === '\t' || input[i + 1] === '\n') {
        quoted = false;
      } else {
        return null;
      }
    } else if (char === '"' && (i === 0 || input[i - 1] === '\t' || input[i - 1] === '\n')) {
      quoted = true;
    } else if (char === '\t' || char === '\n') {
      row.push(cell);
      cell = '';
      if (char === '\n') {
        rows.push(row);
        row = [];
      }
    } else {
      cell += char;
    }
  }
  row.push(cell);
  rows.push(row);
  return !quoted && rows.length > 1 && row.length > 1 && rows.every(r => r.length === row.length) ? rows : null;
}

function escapeCell(cell: string): string {
  // Raw <br> is stripped by the saved-body renderer.
  const text = cell.replaceAll('\n', ' ');
  // Both Markdown renderers emit code spans that MathJax leaves alone.
  // Use a longer delimiter than any backtick run in the cell.
  if (text.indexOf('$') !== text.lastIndexOf('$') || /\\[[(]/.test(text)) {
    let delimiter = '`';
    for (const [run] of text.matchAll(/`+/g)) {
      if (run.length >= delimiter.length) delimiter = run + '`';
    }
    return delimiter + ' ' + text.replaceAll('|', '\\|') + ' ' + delimiter;
  }
  return text
    .replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;')
    .replace(/[\\|*_~\x60[\]]/g, '\\$&')
    .replace(/\t/g, '&#9;');
}

export function enableMarkdownTablePaste(textarea: HTMLTextAreaElement): void {
  textarea.addEventListener('paste', event => {
    const data = event.clipboardData;
    const text = data?.getData('text/plain');
    // A regular paste of tab-indented code must stay untouched. Only use the
    // HTML flavor as a hint, never parse or insert the clipboard markup.
    if (event.defaultPrevented || !text?.includes('\t') || !/<table[\s>]/i.test(data.getData('text/html'))) {
      return;
    }
    const rows = parseRows(text);
    if (!rows) {
      return;
    }
    const lines = rows.map(row => '| ' + row.map(escapeCell).join(' | ') + ' |');
    lines.splice(1, 0, '| ' + rows[0].map(() => '---').join(' | ') + ' |');

    const before = textarea.value.slice(0, textarea.selectionStart);
    const after = textarea.value.slice(textarea.selectionEnd);
    // A single line break lets neighboring rows merge into the new table.
    const prefix = before && !before.endsWith('\n\n') ? (before.endsWith('\n') ? '\n' : '\n\n') : '';
    const suffix = after && !after.startsWith('\n\n') ? (after.startsWith('\n') ? '\n' : '\n\n') : '';
    // Chromium can group insertText with the preceding keystrokes.
    // Moving a collapsed caret and restoring it ends that typing group.
    const cursor = textarea.selectionStart;
    if (cursor > 0 && cursor === textarea.selectionEnd) {
      textarea.setSelectionRange(0, 0);
      textarea.setSelectionRange(cursor, cursor);
    }
    // Keep the replacement a single native undo step. If the browser does
    // not support insertText, let its regular paste proceed.
    if (document.execCommand('insertText', false, prefix + lines.join('\n') + suffix)) {
      event.preventDefault();
    }
  });
}
