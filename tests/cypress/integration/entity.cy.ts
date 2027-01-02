describe('Experiments', () => {
  beforeEach(() => {
    cy.login();
  });
  const entityEdit = () => {
    cy.url().should('include', 'mode=edit');

    // update date
    cy.get('#date_input').type('2021-05-01').blur();
    cy.get('.overlay').first().should('be.visible').should('contain', 'Saved');

    // create Tag
    cy.get('#createTagInput').type('some tag').blur();
    cy.get('.overlay').first().should('be.visible').should('contain', 'Saved');
    // A full-width input would wrap below even a single short tag.
    cy.contains('[data-cy="attached-tag"]', 'some tag').should('be.visible');
    cy.get('[data-cy="tag-input"]').should(input => {
      const tag = input[0].ownerDocument.querySelector('[data-cy="attached-tag"]').getBoundingClientRect();
      const field = input[0].getBoundingClientRect();
      expect(field.left).to.be.at.least(tag.right);
      expect(field.top).to.be.lessThan(tag.bottom);
    });

    // open suggested tags
    cy.get('[data-cy="tagsMenu"] > summary').click();
    cy.get('[data-cy="tagsMenu"]').should('have.attr', 'open');
    // click outside
    cy.get('#createTagInput').click();
    cy.get('[data-cy="tagsMenu"]').should('not.have.attr', 'open');

    // delete tag
    cy.on('window:confirm', () => { return true; });
    cy.contains('some tag').click();
    cy.get('div.tags').contains('some tag').should('not.exist');

    // create step
    cy.get('#stepsDiv .add-step-toggle').first().click();
    cy.get('#stepsDiv .add-step-form:not([hidden])').within(() => {
      cy.get('input[name="step"]')
        .should('be.visible')
        .type('some step');
      cy.get('[data-action="create-step"]').click();
    });
    cy.contains('[data-cy="step-title"]', 'some step').should('be.visible');

    cy.get('[data-cy="edit-step-title"]').click();
    cy.get('[data-cy="step-title-input"]').should('be.visible').and('have.value', 'some step').clear().type('updated step');
    cy.get('[data-cy="save-step"]').click();
    cy.contains('[data-cy="step-title"]', 'updated step').should('be.visible');

    // Schedule a deadline and reminder together.
    cy.intercept('PATCH', '**/api/v2/*/*/steps/*').as('saveDeadline');
    cy.get('[data-cy="edit-step-reminder"]').should('not.exist');
    cy.get('[data-cy="edit-step-deadline"]').click();
    cy.get('[data-cy="step-date-input"]').should('be.visible').type('2099-07-01T09:30');
    cy.get('[data-cy="step-reminder-input"]').should('be.checked');
    cy.get('[data-cy="save-step"]').click();
    cy.wait('@saveDeadline').its('request.body').should('include', {deadline_notif: 1}).and('have.property', 'deadline');
    cy.get('[data-cy="step-row"]').should('have.attr', 'data-deadline-notif', '1');

    // The bell opens the same form and can remove the reminder without removing the deadline.
    cy.get('[data-cy="edit-step-reminder"]').click();
    cy.get('[data-cy="step-date-input"]').should('have.value', '2099-07-01T09:30');
    cy.get('[data-cy="step-reminder-input"]').should('be.checked').uncheck();
    cy.get('[data-cy="save-step"]').click();
    cy.wait('@saveDeadline').its('request.body').should('include', {deadline_notif: 0}).and('have.property', 'deadline');
    cy.get('[data-cy="step-row"]').should('have.attr', 'data-deadline-notif', '0');
    cy.get('[data-cy="edit-step-reminder"]').should('be.visible');

    // Complete the step and refresh its progress.
    cy.get('[data-cy="toggle-step-completion"]').check();
    cy.get('[data-cy="step-progress"]').should('have.attr', 'value', '1');

    // Delete the step directly from its row.
    cy.get('[data-cy="delete-step"]').click();
    cy.contains('[data-cy="step-title"]', 'updated step').should('not.exist');
    cy.get('#stepsDiv').should('not.contain.text', 'Default group');
  };

  const entityComment = () => {
    // go in view mode
    cy.get('[data-action="update-entity-body"][data-redirect="view"]').click();
    cy.url().should('include', 'mode=view');

    cy.get('#commentsCreateArea').type('This is a very nice experiment');
    cy.get('[data-action="create-comment"]').click();
    cy.get('#commentsDiv').contains('Toto Le sysadmin commented').should('be.visible');
    cy.get('[data-action="destroy-comment"]').click();
    cy.get('#commentsDiv').contains('Toto Le sysadmin commented').should('not.exist');
    cy.htmlvalidate();
  };

  const entityDuplicate = () => {
    // keep the original entity url in memory
    cy.url().then(url => {
      cy.log(url);
      cy.get('[data-target="duplicateModal"]').click()
        .get('[data-action="duplicate"]').click();
      cy.get('#documentTitle').should('be.visible').should('contain', ' I');
      // destroy the duplicated entity now
      entityDestroy();
      // go back to the original entity
      cy.visit(url);
    });
  };

  const entityDestroy = () => {
    cy.get('button[title="More options"]').click();
    cy.get('button[data-action="toggle-modal"][data-target="deleteSelectedEntitiesModal"]').click();
    cy.get('button[data-action="delete-selected-entities"]').should('be.disabled');
    // the delete button for some use-cases is voluntarily delayed for 2.5s
    cy.wait(2500);
    cy.get('button[data-action="delete-selected-entities"]').should('not.be.disabled').click();
  };

  // pick a category and a status with the mouse only, then reload so the next steps start from a clean page
  const entityCatStat = (categoryTarget: string, statusTarget: string) => {
    cy.get('[data-cy="category-picker-btn"]').click();
    cy.contains('.catstat-picker .ts-dropdown .option', categoryTarget).click();
    cy.get('[data-cy="category-picker-btn"]').should('contain', categoryTarget);

    cy.get('[data-cy="status-picker-btn"]').click();
    cy.contains('.catstat-picker .ts-dropdown .option', statusTarget).click();
    cy.get('[data-cy="status-picker-btn"]').should('contain', statusTarget);

    // both were saved
    cy.reload();
    cy.get('[data-cy="category-picker-btn"]').should('contain', categoryTarget);
    cy.get('[data-cy="status-picker-btn"]').should('contain', statusTarget);
  };

  it('Create a resource category', () => {
    const catname = 'Justice';
    cy.visit('/resources-categories.php');
    cy.htmlvalidate();
    cy.openModal('[data-target="createCatStatModal"]', '#createCatStatModal');
    cy.get('#createCatStatName').should('have.focus').type(catname);
    cy.get('[data-action="create-catstat"]').click();
    //cy.get('#catStatDiv').should('contain', catname);
  });

  it('Preview resource category colors', () => {
    const catname = `Cypress preview ${Date.now()}`;
    cy.visit('/resources-categories.php');
    // create our own category so this test can run standalone
    cy.openModal('[data-target="createCatStatModal"]', '#createCatStatModal');
    cy.get('#createCatStatName').should('have.focus').type(catname);
    cy.get('[data-action="create-catstat"]').click();

    cy.get(`[data-cy="expcatName"][value="${catname}"]`)
      .closest('[data-catstat-row]')
      .as('categoryRow');

    // preview reacts immediately to the color inputs
    cy.get('@categoryRow').find('[data-target="color"]').invoke('val', '#ffffff').trigger('input');
    cy.get('@categoryRow').find('[data-target="color_fg"]').invoke('val', '#000000').trigger('input');

    cy.get('@categoryRow').find('[data-catstat-preview]')
      .should('contain', catname)
      .and('have.css', 'background-color', 'rgb(255, 255, 255)')
      .and('have.css', 'color', 'rgb(0, 0, 0)');

    cy.get('@categoryRow').find('[data-catstat-contrast]')
      .should('contain', 'AAA 21.0:1');

    // cleanup
    cy.on('window:confirm', () => true);
    cy.get('@categoryRow').find('[data-action="destroy-catstat"]').click();
  });

  it('keeps the editor open after a failed save and retries without fetching the page', () => {
    cy.request('POST', '/api/v2/experiments', { title: 'Cypress toolbar save' }).then(response => {
      cy.extractIdFromLocation(response).then(id => {
        const endpoint = `/api/v2/experiments/${id}`;
        cy.visit(`/experiments.php?mode=edit&id=${id}`);
        cy.get('#body_area_ifr').should('be.visible');
        cy.get('#editor-skeleton').should('not.exist');
        cy.get('#user-prefs').invoke('attr', 'data-lang').then(lang => {
          cy.get('script[src^="/assets/tinymce-lang-"]').should('have.length', 1)
            .and('have.attr', 'src').and('include', `tinymce-lang-${lang}.bundle.js`);
        });
        cy.document().then(doc => {
          cy.intercept({ method: 'PATCH', url: endpoint, times: 1 }, {
            statusCode: 500, body: { message: 'Save rejected' },
          }).as('rejected');
          cy.get('[data-action="update-entity-body"][data-redirect="view"]').click();
          cy.wait('@rejected');
          cy.get('.overlay-error').should('contain.text', 'Save rejected');
          cy.document().should('equal', doc);

          cy.intercept('GET', '**/experiments.php?*').as('reloadPage');
          cy.intercept('PATCH', endpoint).as('retry');
          cy.get('[data-action="update-entity-body"]:not([data-redirect])').click();
          cy.wait('@retry').its('response.statusCode').should('eq', 200);
          cy.get('.overlay-success').should('contain.text', 'Saved');
          cy.get('@reloadPage.all').should('have.length', 0);
          cy.document().should('equal', doc);
        });
        cy.request('DELETE', endpoint);
      });
    });
  });

  it('Create and edit an experiment', () => {
    cy.createEntity('experiment', 'Cypress created experiment').then(() => {
      cy.get('[data-cy="entity-type-label"]').should('be.visible').invoke('text').should('match', /^Experiment #\d+$/);
      entityCatStat('Demo', 'Success');
      entityEdit();
      entityComment();
      entityDuplicate();
      entityDestroy();
      entityRestore('experiments.php');
      entityList('experiments.php');
    });
  });

  it('Create and edit an item', () => {
    cy.createEntity('item', 'Cypress created resource').then(() => {
      cy.get('[data-cy="entity-type-label"]').should('be.visible').invoke('text').should('match', /^Resource #\d+$/);
      entityCatStat('Justice', 'In stock');
      entityEdit();
      entityComment();
      entityDuplicate();
      entityDestroy();
      entityRestore('database.php');
      entityList('database.php');
    });
  });

  it('Jump from a step to its link in the main text', () => {
    cy.request('POST', '/api/v2/experiments', { title: `Cypress step link ${Date.now()}` }).then(resp => {
      cy.extractIdFromLocation(resp).then(id => {
        // one step inserted in the main text, one not
        cy.request('POST', `/api/v2/experiments/${id}/steps`, { body: 'linked step' }).then(stepResp => {
          cy.extractIdFromLocation(stepResp).then(stepId => {
            cy.request('POST', `/api/v2/experiments/${id}/steps`, { body: 'other step' });
            cy.request('PATCH', `/api/v2/experiments/${id}`, {
              body: `<p>Intro</p><p><a href="?mode=view&amp;id=${id}&amp;highlightstep=${stepId}#step_view_${stepId}">linked step</a></p>`,
            });
            cy.visit(`/experiments.php?mode=view&id=${id}`);
            cy.get('[data-action="scroll-to-step-in-body"]').should('have.length', 1)
              .and('have.attr', 'data-stepid', String(stepId))
              .click();
            cy.get('#body_view a.highlighted').should('contain', 'linked step');
          });
        });
      });
    });
  });

  it('Delete a resource category', () => {
    const catname = 'Justice';
    cy.visit('/resources-categories.php');
    cy.htmlvalidate();
    cy.get(`[data-cy=expcatName][value="${catname}"]`)
      .closest('li.list-group-item')
      .find('[data-action="destroy-catstat"]')
      .wait(500)
      .click();
    cy.get('input[data-cy=expcatName][value="Justice"]').should('not.exist');
  });

  const entityRestore = (publicUrl: string) => {
    cy.visit(`/${publicUrl}`);
    cy.htmlvalidate();
    cy.get('[aria-label="Show more filters"]').click();
    // filter deleted items
    cy.get('select[name="state"]').select('3');
    cy.get('[data-cy="moreFiltersMenu"]').should('have.attr', 'open');
    cy.get('.sidebar-page-title [aria-current="page"]').click();
    cy.get('[data-cy="moreFiltersMenu"]').should('not.have.attr', 'open');
    // restore
    cy.get('[data-action="restore-entity-showmode"]').first().click();
    cy.get('.overlay').first().should('be.visible').should('contain', 'Saved');
  };

  const entityList = (publicUrl: string) => {
    cy.visit(`/${publicUrl}`);
    cy.get('#itemList').should('be.visible').find('a[href*="mode=view"]').first().click();
    cy.get('a[title="Back to listing"][aria-label="Back to listing"]').should('be.visible').click();
    // ensure there's no wrong listing
    cy.get('body').should('not.contain.html',
      '<div role="status" class="alert alert-danger">',
    );
  };
});
