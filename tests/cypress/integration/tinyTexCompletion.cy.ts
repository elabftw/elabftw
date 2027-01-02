describe('Complete TeX commands in the rich text editor', () => {
  let endpoint: string;
  const body = () => cy.get<HTMLIFrameElement>('#body_area_ifr')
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
