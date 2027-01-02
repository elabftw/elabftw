const body = '[data-cy="markdown-body"]';
const menu = '[data-cy="tex-completion"]';

describe('Complete TeX commands in Markdown', () => {
  let endpoint: string;

  beforeEach(() => {
    endpoint = '';
    cy.login();
    cy.request('POST', '/api/v2/experiments', { title: 'TeX completion', content_type: 2 })
      .then(response => cy.extractIdFromLocation(response))
      .then(id => {
        endpoint = '/api/v2/experiments/' + id;
        cy.visit('/experiments.php?mode=edit&id=' + id);
      });
    cy.get('[data-cy="markdown-preview"]').should('be.visible');
    cy.get(body).clear();
  });

  afterEach(() => {
    if (endpoint) cy.request('DELETE', endpoint);
  });

  it('inserts a fraction at the cursor and moves inside its first argument', () => {
    cy.get(body).type('結果 $x=$' + '{leftarrow}\\fr');
    cy.get(menu).should('be.visible').and('contain.text', '\\frac{}{}');
    cy.get(body).type('{enter}1').should('have.value', '結果 $x=\\frac{1}{}$');
    cy.get(menu).should('not.exist');
  });

  it('navigates suggestions and accepts a command with Tab', () => {
    cy.get(body).type('$$\\s{downarrow}');
    cy.get(menu).find('[aria-selected="true"]').should('have.text', '\\sum_{}^{}');
    cy.press(Cypress.Keyboard.Keys.TAB);
    cy.get(body).type('i');
    cy.get(body).should('have.value', '$$\\sum_{i}^{}');
  });

  it('supports bracket delimiters, mouse selection and multiline environments', () => {
    // In a paragraph, Markdown turns two backslashes into one. Alone on its line, a single one opens display math.
    for (const opening of ['\\[\n', '\\\\[']) {
      cy.get(body).clear().type(opening + '\\beg');
      cy.contains(menu + ' li', '\\begin{matrix}').click();
      cy.get(body).type('x').should('have.value', opening + '\\begin{matrix}\nx\n\\end{matrix}');
    }
  });

  it('keeps environments on one line where a line break would end the block', () => {
    const table = '| A | B |\n| --- | --- |\n';
    for (const prefix of [table + '| $', '# $', '> $', '> $$\n> ', '- $']) {
      cy.get(body).clear().type(prefix + '\\beg');
      cy.contains(menu + ' li', '\\begin{matrix}').click();
      cy.get(body).type('x').should('have.value', prefix + '\\begin{matrix}x\\end{matrix}');
    }
  });

  it('suggests aligned, which is valid after other content', () => {
    cy.get(body).type('$x=\\beg');
    cy.get(menu).find('[aria-selected="true"]').should('have.text', '\\begin{aligned}');
    cy.contains(menu + ' li', '\\begin{align}').should('not.exist');
  });

  it('only accepts parenthesis and bracket delimiters that survive Markdown escaping', () => {
    for (const prefix of ['', '| A |\n| --- |\n| ']) {
      for (const text of ['\\(\\fr', 'text \\[\\fr', '\\\\(x\\\\) \\fr']) {
        cy.get(body).clear().type(prefix + text);
        cy.get(menu).should('not.exist');
      }
      cy.get(body).clear().type(prefix + '\\\\(\\fr');
      cy.get(menu).should('be.visible');
    }
  });

  it('completes commands at the start of display math lines, even after blank lines', () => {
    for (const opening of ['$$\n', '\\[\n\n']) {
      cy.get(body).clear().type(opening + '\\fr{enter}1');
      cy.get(body).should('have.value', opening + '\\frac{1}{}');
    }
    cy.get(body).clear().type('$$\n\n$$\n\\fr');
    cy.get(menu).should('not.exist');
  });

  it('accepts a command after a row break but ignores escaped commands', () => {
    const row = '$$a&b' + '\\'.repeat(2);
    cy.get(body).type(row + '\\fr{enter}1').should('have.value', row + '\\frac{1}{}');
    cy.get(body).clear().type(row + '\\\\fr');
    cy.get(menu).should('not.exist');
  });

  it('respects quoted and list fences until a matching fence closes', () => {
    cy.get(body).type('> ~~~~tex\n> ~~~\n> ```\n> $\\fr');
    cy.get(menu).should('not.exist');
    cy.get(body).type('\n> ~~~~~\n> $\\fr');
    cy.get(menu).should('be.visible');
    cy.get(body).clear().type('1. > ~~~tex\n   > $\\fr');
    cy.get(menu).should('not.exist');
    cy.get(body).type('\n\n$\\fr');
    cy.get(menu).should('be.visible');
  });

  it('keeps literal list markers inside fenced code', () => {
    cy.get(body).type('```tex\n- ```\n$\\fr');
    cy.get(menu).should('not.exist');
    cy.get(body).type('\n```\n$\\fr');
    cy.get(menu).should('be.visible');
  });

  it('only carries standalone display delimiters across lines', () => {
    for (const opener of ['$$', '\\[']) {
      cy.get(body).clear().type(opener + ' costs\n\nSome \\fr');
      cy.get(menu).should('not.exist');
      cy.get(body).clear().type('prefix ' + opener + '\n\\fr');
      cy.get(menu).should('not.exist');
    }
    for (const text of ['$$\n$$ text\n', '$$\nx\n$$ text\n', '\\[\nx\\] text ']) {
      cy.get(body).clear().type(text + '\\fr');
      cy.get(menu).should('not.exist');
    }
    cy.get(body).clear().type('$$\nx\n$$ text $\\fr');
    cy.get(menu).should('be.visible');
    cy.get(body).clear().type('\\[\nx\\\\] text\n\\fr');
    cy.get(menu).should('be.visible');
  });

  it('limits math and code to the current Markdown table cell', () => {
    const table = '| A | B |\n| --- | --- |\n';
    for (const row of ['| $5 | \\fr', '| $x=` | \\fr']) {
      cy.get(body).clear().type(table + row);
      cy.get(menu).should('not.exist');
    }
    for (const row of ['| $\\fr', '| $x\\|y\\fr', '| ` | $\\fr']) {
      cy.get(body).clear().type(table + row);
      cy.get(menu).should('be.visible');
    }
    const header = '| $5 | B ';
    cy.get(body).clear().type(header + '|\n| --- | --- |\n| a | b |');
    cy.get<HTMLTextAreaElement>(body).then(([input]) => {
      input.setSelectionRange(header.length, header.length);
    });
    cy.get(body).type('\\fr');
    cy.get(menu).should('not.exist');
    cy.get(body).type(' $\\fr');
    cy.get(menu).should('be.visible');
  });

  it('completes commands inside a matrix inserted in inline math', () => {
    cy.get(body).type('$x=\\beg');
    cy.contains(menu + ' li', '\\begin{matrix}').click();
    cy.get(body).type('\\al{enter}').should('have.value', '$x=\\begin{matrix}\n\\alpha \n\\end{matrix}');
  });

  it('skips inline code even after a math opener', () => {
    cy.get(body).type('$x=`\\fr');
    cy.get(menu).should('not.exist');
    cy.get(body).type('` + \\fr');
    cy.get(menu).should('be.visible');
  });

  it('ignores HTML code in paragraphs and table cells', () => {
    for (const prefix of ['', '| A |\n| --- |\n| ']) {
      cy.get(body).clear().type(prefix + '<code>$5</code> \\fr');
      cy.get(menu).should('not.exist');
      cy.get(body).clear().type(prefix + '<CODE class="tex">$\\fr');
      cy.get(menu).should('not.exist');
      cy.get(body).type('</CODE> $\\fr');
      cy.get(menu).should('be.visible');
    }
  });

  it('keeps literal backticks and subsequent display formulas in display math', () => {
    cy.get(body).type('$$\n\\text{`x}+\\fr', { parseSpecialCharSequences: false });
    cy.get(menu).should('be.visible');
    for (const text of ['$$\nx\n$$ text\n\\[\n', '\\[\nx\\] text\n$$\n']) {
      cy.get(body).clear().type(text + '\\fr');
      cy.get(menu).should('be.visible');
    }
  });

  it('only accepts the primary mouse button', () => {
    cy.get(body).type('$\\fr');
    for (const button of [1, 2]) {
      cy.get(menu).find('li').first().trigger('mousedown', { button });
      cy.get(body).should('have.value', '$\\fr');
    }
    cy.get(menu).find('li').first().click();
    cy.get(body).should('have.value', '$\\frac{}{}');
  });

  it('dismisses on Escape, caret movement and input composition', () => {
    cy.get(body).type('$\\a');
    cy.get(menu).should('be.visible');
    cy.get(body).type('{esc}');
    cy.get(menu).should('not.exist');
    cy.get(body).type('l');
    cy.get(menu).should('be.visible');
    cy.get(body).then(([el]) => el.dispatchEvent(new CompositionEvent('compositionstart')));
    cy.get(menu).should('not.exist');
    cy.get(body).then(([el]) => el.dispatchEvent(new CompositionEvent('compositionend')));
    cy.get(body).type('p');
    cy.get(menu).should('be.visible');
    cy.get(body).type('{leftarrow}');
    cy.get(menu).should('not.exist');
    cy.get(body).should('have.value', '$\\alp');
  });

  it('ignores prose, closed math, escaped delimiters and Markdown code', () => {
    for (const text of ['plain \\fr', '$x$ \\fr', '\\$\\fr', '$\\\\fr', '`$\\fr', '```tex\n$$\\fr', '~~~\n$\\fr']) {
      cy.get(body).clear().type(text);
      cy.get(menu).should('not.exist');
    }
  });
});
