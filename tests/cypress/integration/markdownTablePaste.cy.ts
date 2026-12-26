const body = '[data-cy="markdown-body"]';

function paste(text: string, html = '<table></table>', convert = true) {
  cy.get<HTMLTextAreaElement>(body).focus().then(([textarea]) => {
    const win = textarea.ownerDocument.defaultView;
    const data = new win.DataTransfer();
    data.setData('text/plain', text);
    data.setData('text/html', html);
    const event = new win.ClipboardEvent('paste', { clipboardData: data, bubbles: true, cancelable: true });
    textarea.dispatchEvent(event);
    expect(event.defaultPrevented).to.equal(convert);
  });
}

describe('Paste spreadsheet cells in Markdown', () => {
  beforeEach(() => {
    cy.login();
    cy.request('POST', '/api/v2/experiments', { title: 'Table paste', content_type: 2 })
      .then(response => cy.extractIdFromLocation(response))
      .then(id => cy.visit(`/experiments.php?mode=edit&id=${id}`));
  });

  it('preserves empty cells and escapes Markdown and HTML inside a cell', () => {
    paste('\tSample\tValue\r\n1\tA|B\t\r\n2\t<x>\t0\r\n', '<table><tr><td>ignored</td></tr></table>');
    cy.get(body).should('have.value', '|  | Sample | Value |\n| --- | --- | --- |\n| 1 | A\\|B |  |\n| 2 | &lt;x&gt; | 0 |');
  });

  it('keeps embedded newlines, tabs and escaped quotes inside quoted cells', () => {
    cy.get(body).type('replace me{selectall}');
    paste('Name\tNote\nA\t"one\ntwo\t""three"""');
    cy.get(body).should('have.value', '| Name | Note |\n| --- | --- |\n| A | one<br>two&#9;"three" |');
  });

  it('undoes just the table when pasted immediately after typing', () => {
    cy.get(body).type('Context');
    paste('A\tB\n1\t2');
    cy.get(body).should('have.value', 'Context\n\n| A | B |\n| --- | --- |\n| 1 | 2 |');
    cy.document().then(doc => doc.execCommand('undo'));
    cy.get(body).should('have.value', 'Context');
  });

  it('leaves plain text, single rows, uneven rows and incomplete quotes to the browser', () => {
    paste('a\tb\nc\td', '', false);
    paste('a\tb', undefined, false);
    paste('a\tb\nc', undefined, false);
    paste('a\tb\nc\t"d', undefined, false);
    cy.get(body).should('have.value', '');
  });
});
