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
            cy.get('#personal-folders [data-cy=folder-root]').click();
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

  it('lets the team admin publish, nest and remove shared folders independently', () => {
    cy.login();
    const tags = '/api/v2/teams/current/tags';
    const parent = `Shared parent ${Date.now()}`;
    const child = `Shared child ${Date.now()}`;
    cy.request('POST', tags, { tag: parent }).then(res => cy.extractIdFromLocation(res)).as('parentId');
    cy.request('POST', tags, { tag: child }).then(res => cy.extractIdFromLocation(res)).as('childId');
    cy.visit('/dashboard.php?folder=0&tree=shared');
    cy.get('[data-cy=edit-shared-folders]').click();
    for (const tag of [parent, child]) {
      cy.get('[data-shared-tag]').select(tag);
      cy.get('[data-action=add-shared-folder]').click();
      cy.contains('#shared-folders [data-cy=move-folder]', tag).should('be.visible');
    }
    cy.contains('#shared-folders [data-cy=move-folder]', child).click();
    cy.contains('#shared-folders [data-cy=move-folder]', parent).click();
    cy.contains('#shared-folders .folder-children [data-cy=move-folder]', child).should('be.visible');
    cy.get('[data-cy=edit-shared-folders]').click();
    cy.contains('#shared-folders a', child).click();
    cy.location('search').should('include', 'tree=shared');
    cy.get('#folder-contents .breadcrumb').should('contain', parent).and('contain', child);
    cy.contains('#personal-folders a', child).should('not.have.attr', 'aria-current');
    cy.get('[data-cy=edit-shared-folders]').click();
    cy.contains('#shared-folders [data-cy=folder-row]', parent).find('[data-action=remove-shared-folder]').click();
    cy.get('#folder-contents .breadcrumb').should('not.contain', parent).and('contain', child);
    cy.contains('#personal-folders a', parent).should('exist');
    cy.get<number>('@childId').then(id => cy.request('DELETE', `${tags}/${id}`));
    cy.get<number>('@parentId').then(id => cy.request('DELETE', `${tags}/${id}`));
  });
});
