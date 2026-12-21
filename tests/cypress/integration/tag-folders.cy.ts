describe('Tag folders', () => {
  it('moves a tag on the dashboard and browses only the deepest matching folder', () => {
    cy.login();
    const prefix = `Cypress folders ${Date.now()}`;
    const parent = `${prefix} A`;
    const child = `${prefix} B`;
    const tags = '/api/v2/teams/current/tags';
    cy.request('POST', '/api/v2/experiments', { title: prefix }).then(response => {
      cy.extractIdFromLocation(response).then(id => {
        const attach = (tag: string) => cy.request('POST', `/api/v2/experiments/${id}/tags`, { tag })
          .then(res => cy.extractIdFromLocation(res));
        attach(parent).then(a => {
          attach(child).then(b => {
            cy.visit('/dashboard.php');
            cy.get('[data-cy=edit-folders]').click();
            cy.get('[data-cy=filter-folders]').type(prefix);
            cy.intercept('PATCH', `${tags}/${b}`).as('moveTag');
            const dataTransfer = new DataTransfer();
            cy.contains('[data-cy=move-folder]', child).trigger('dragstart', { dataTransfer });
            cy.contains('[data-cy=move-folder]', parent).trigger('dragover', { dataTransfer }).trigger('drop', { dataTransfer });
            cy.wait('@moveTag').its('request.body.parent_id').should('eq', Number(a));
            cy.get('[data-cy=filter-folders]').should('have.value', '');
            cy.get('[data-cy=edit-folders]').click();
            cy.contains('[data-cy=folder-row] a', parent).click();
            cy.get('[data-cy=folder-entry]').should('not.exist');
            cy.contains('[data-cy=subfolder]', child).click();
            cy.contains('[data-cy=folder-entry]', prefix).should('have.attr', 'href', `experiments.php?mode=view&id=${id}`);
            cy.get('[data-cy=edit-folders]').click();
            cy.contains('[data-cy=move-folder]', child).click();
            cy.get('[data-cy=folder-root]').click();
            cy.wait('@moveTag').its('request.body.parent_id').should('eq', 0);
            cy.get('[data-cy=folder-contents]').should('not.contain', parent);
            cy.request('DELETE', `/api/v2/experiments/${id}`);
            cy.request('DELETE', `${tags}/${b}`);
            cy.request('DELETE', `${tags}/${a}`);
          });
        });
      });
    });
  });
});
