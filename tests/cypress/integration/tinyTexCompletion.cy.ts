describe('Complete TeX commands in the rich text editor', () => {
  let endpoint: string;
  const body = () => cy.get<HTMLIFrameElement>('[data-cy="entity-body-editor"] iframe')
    .its('0.contentDocument.body').should('exist').then(el => cy.wrap(el));

  beforeEach(() => {
    endpoint = '';
    cy.login();
    cy.request('POST', '/api/v2/experiments', { title: 'TinyMCE TeX completion', content_type: 1 })
      .then(response => cy.extractIdFromLocation(response))
      .then(id => {
        endpoint = '/api/v2/experiments/' + id;
        cy.visit('/experiments.php?mode=edit&id=' + id);
      });
    body().should('have.attr', 'contenteditable', 'true');
    body().clear();
  });

  afterEach(() => {
    if (endpoint) cy.request('DELETE', endpoint);
  });

  it('keeps the closing delimiter and puts the caret in the numerator', () => {
    body().type('$x=$' + '{leftarrow}\\fr');
    cy.contains('[role="menu"]', '\\frac{}{}').should('be.visible');
    body().type('{enter}1').should('have.text', '$x=\\frac{1}{}$');
  });

  it('keeps a completed command when Enter precedes the next lookup', () => {
    body().type('$\\i');
    cy.contains('[role="menu"]', '\\int_{}^{}').should('be.visible');
    // Keep the pending lookup from running between the final letter and Enter.
    cy.clock();
    body().type('n{enter}', { delay: 0 });
    body().find('p').should('have.length', 2).first().should('have.text', '$\\in');
  });

  it('does not inherit math from or across ignored content', () => {
    cy.clock();
    for (const prefix of ['<code>$5</code>', '<span class="mathjax-ignore">$5</span>', '$<code>x</code>']) {
      body().invoke('html', '<p>' + prefix + ' prose</p>');
      body().type('{moveToEnd} \\fr');
      // Let TinyMCE run its debounced lookup before checking for an absent menu.
      cy.tick(100);
      cy.contains('[role="menu"]', '\\frac{}{}').should('not.exist');
      body().type('{enter}');
      body().find('p').should('have.length', 2);
    }
  });

  it('keeps math across inline formatting after ignored content', () => {
    body().invoke('html', '<p><code>$5</code> <strong>$x</strong>=</p>');
    body().type('{moveToEnd}\\fr');
    cy.contains('[role="menu"]', '\\frac{}{}').should('be.visible');
    body().type('{enter}1').should('have.text', '$5 $x=\\frac{1}{}');
  });

  it('inserts a matrix in the same paragraph by mouse', () => {
    body().type('\\[\\beg');
    cy.contains('[role="menuitem"]', '\\begin{matrix}').click();
    body().type('x').should('have.text', '\\[\\begin{matrix}x\\end{matrix}');
  });

  it('separates a completed symbol from the following letter', () => {
    body().type('$\\al');
    cy.contains('[role="menu"]', '\\alpha').should('be.visible');
    body().type('{enter}x');
    body().invoke('text').should('match', /^\$\\alpha\sx$/);
  });
});
