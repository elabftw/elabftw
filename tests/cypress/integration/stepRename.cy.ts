describe('Renaming a linked step', () => {
  let experimentId: number | undefined;
  let stepId: number;

  beforeEach(() => {
    experimentId = undefined;
    cy.login();
  });

  afterEach(() => {
    if (experimentId) cy.request('DELETE', `/api/v2/experiments/${experimentId}`);
  });

  function setup(markdown: boolean) {
    cy.request('POST', '/api/v2/experiments', {title: 'Linked steps', content_type: markdown ? 2 : 1})
      .then(response => cy.extractIdFromLocation(response))
      .then(id => {
        experimentId = id;
        const endpoint = `/api/v2/experiments/${id}`;
        const createStep = () => cy.request('POST', `${endpoint}/steps`, {body: 'Mix'})
          .then(response => cy.extractIdFromLocation(response));
        createStep().then(first => {
          stepId = first;
          createStep().then(second => {
            const link = (step: number, label = 'Mix') => {
              const href = `?mode=view&id=${id}&highlightstep=${step}#step_view_${step}`;
              return markdown ? `[${label}](${href})` : `<a href="${href}">${label}</a>`;
            };
            const text = `Mix solution. ${link(second)} ${link(first)} ${link(first, 'Custom')} ${link(first)}`;
            cy.request('PATCH', endpoint, {body: markdown ? text : `<p>${text}</p>`});
            cy.visit(`/experiments.php?mode=edit&id=${id}`);
          });
        });
      });
  }

  function rename() {
    cy.then(() => {
      cy.get(`#step_${stepId} [data-cy="edit-step-title"]`).click();
    });
    cy.get('[data-cy="step-title-input"]').should('be.visible').clear().type('Stir');
    cy.get('[data-cy="save-step"]').click();
  }

  it('updates only the matching TinyMCE links, including repeated links', () => {
    setup(false);
    const body = () => cy.get<HTMLIFrameElement>('#body_area_ifr').its('0.contentDocument.body');
    body().should('contain.text', 'Mix solution. Mix Mix Custom Mix');
    rename();
    body().should('contain.text', 'Mix solution. Mix Stir Custom Stir');
  });

  it('leaves Markdown intact on failure and updates only the matching links on retry', () => {
    setup(true);
    cy.get('#body_area').invoke('val').then(value => {
      const original = String(value);
      const href = `?mode=view&id=${experimentId}&highlightstep=${stepId}#step_view_${stepId}`;
      const expected = original.replaceAll(`[Mix](${href})`, `[Stir](${href})`);
      expect(expected).not.to.equal(original);
      cy.intercept({method: 'PATCH', url: `**/experiments/${experimentId}/steps/${stepId}`, times: 1},
        {statusCode: 400, body: {message: 'Rejected rename'}}).as('rejectRename');
      rename();
      cy.wait('@rejectRename');
      cy.get('[data-cy="save-step"]').should('be.enabled');
      cy.get('#body_area').should('have.value', original);
      cy.get('[data-cy="save-step"]').click();
      cy.get('#body_area').should('have.value', expected);
    });
  });
});
