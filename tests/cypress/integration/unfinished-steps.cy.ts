describe('Unfinished steps', () => {
  beforeEach(() => {
    cy.viewport(1440, 900);
    cy.login();
  });

  // Open the Steps flyout explicitly; utility panels are no longer persisted.
  const visitDashboardWithSteps = () => {
    cy.visit('/dashboard.php', {
      onBeforeLoad(win) {
        win.localStorage.setItem('todolistStepsShowTeam', '0');
      },
    });
    cy.get('#workspace-sidebar').should('have.attr', 'data-initialized', 'true');
    cy.get('#stepsPanelOpener').scrollIntoView().focus().trigger('keydown', {key: 'ArrowRight'});
    cy.get('#stepsPanel').should('be.visible');
  };

  // regression test for https://github.com/elabftw/elabftw/issues/7814
  it('finishes a step from the dashboard Steps flyout', () => {
    cy.request('POST', '/api/v2/experiments', { title: `Cypress unfinished step ${Date.now()}` }).then(resp => {
      cy.extractIdFromLocation(resp).then(id => {
        cy.request('POST', `/api/v2/experiments/${id}/steps`, { body: 'step to finish' }).then(stepResp => {
          cy.extractIdFromLocation(stepResp).then(stepId => {
            // a second step that stays unfinished, so we know when the steps are rendered
            cy.request('POST', `/api/v2/experiments/${id}/steps`, { body: 'step left unfinished' }).then(otherStepResp => {
              cy.extractIdFromLocation(otherStepResp).then(otherStepId => {
                cy.intercept('PATCH', `/api/v2/experiments/${id}/steps/${stepId}`).as('finishStep');

                // check the step from the Steps flyout
                visitDashboardWithSteps();
                cy.get(`#todo_step_experiments_${stepId}`).should('not.be.checked').check();
                cy.wait('@finishStep').its('response.statusCode').should('eq', 200);

                // reopen the experiment: the step is finished
                cy.visit(`/experiments.php?mode=view&id=${id}`);
                cy.get(`#stepCheckbox_${stepId}`).should('be.checked');
                cy.get(`#stepCheckbox_${otherStepId}`).should('not.be.checked');

                // reopen the Steps flyout: the step is not listed in the unfinished steps anymore
                visitDashboardWithSteps();
                cy.get(`#todo_step_experiments_${otherStepId}`).should('exist');
                cy.get(`#todo_step_experiments_${stepId}`).should('not.exist');

                cy.request('DELETE', `/api/v2/experiments/${id}`);
              });
            });
          });
        });
      });
    });
  });
});
