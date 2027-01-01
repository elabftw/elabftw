const userWebhooksPage = '/ucp.php?tab=6';

// the same component is used for the webhooks of the instance, of the team and of the user
const pages = ['/sysconfig.php', '/admin.php', userWebhooksPage];

const webhook = { url: 'https://example.org/', events: ['item.updated'], enabled: 1, consecutive_failures: 0, last_error: null, disabled_at: null };

describe('Webhooks component', () => {
  beforeEach(() => {
    cy.login();
  });

  pages.forEach(path => {
    it(`creates, edits, disables and deletes a webhook on ${path}`, () => {
      const name = `Cypress webhook ${Date.now()}`;
      const url = 'https://example.org/cypress-webhook';

      cy.visit(path);
      cy.get('[data-cy="webhooks"]').as('webhooks');

      // CREATE: the error of the api is shown in the form, and what was typed is kept
      cy.get('@webhooks').find('[data-cy="webhook-add"]').click();
      cy.get('@webhooks').find('[data-cy="webhook-name"]').type(name);
      cy.get('@webhooks').find('[data-cy="webhook-url"]').type(`${url}#fragment`);
      cy.get('@webhooks').find('[data-cy="webhook-event-experiment.created"]').check();
      cy.get('@webhooks').find('[data-cy="webhook-save"]').click();
      cy.get('@webhooks').find('[data-cy="webhook-form-error"]').should('contain', 'fragment');
      cy.get('@webhooks').find('[data-cy="webhook-name"]').should('have.value', name);

      cy.get('@webhooks').find('[data-cy="webhook-url"]').clear();
      cy.get('@webhooks').find('[data-cy="webhook-url"]').type(url);
      cy.get('@webhooks').find('[data-cy="webhook-save"]').click();
      cy.get('@webhooks').find('[data-cy="webhook-form"]').should('not.exist');
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name)
        .should('contain', url)
        .and('contain', 'Experiment created')
        .and('contain', 'Enabled');

      // SECRET: shown after creation, and can be hidden
      cy.get('@webhooks').find('[data-cy="webhook-secret"]').invoke('val').should('match', /^[0-9a-f]{64}$/);
      cy.window().then(win => {
        Object.defineProperty(win.navigator, 'clipboard', {
          configurable: true,
          value: { writeText: cy.stub().resolves().as('copySecret') },
        });
      });
      cy.get('@webhooks').find('[data-cy="webhook-secret"]').invoke('val').then(secret => {
        cy.get('@webhooks').find('[data-cy="webhook-copy"]').click();
        cy.get('@copySecret').should('have.been.calledWithExactly', secret);
      });
      // open the form too, so all the parts of the component are validated
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name).find('[data-cy="webhook-edit"]').click();
      cy.get('@webhooks').find('[data-cy="webhook-form"]').should('be.visible');
      cy.get('#loading-spinner').should('not.exist');
      cy.htmlvalidate();
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name).find('[data-cy="webhook-secret-toggle"]').click();
      cy.get('@webhooks').find('[data-cy="webhook-secret"]').should('not.exist');

      // EDIT
      cy.get('@webhooks').find('[data-cy="webhook-name"]').should('have.value', name);
      cy.get('@webhooks').find('[data-cy="webhook-name"]').type(' edited');
      cy.get('@webhooks').find('[data-cy="webhook-event-experiment.created"]').should('be.checked').uncheck();
      cy.get('@webhooks').find('[data-cy="webhook-event-item.status_changed"]').check();
      cy.get('@webhooks').find('[data-cy="webhook-save"]').click();
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', `${name} edited`)
        .should('contain', 'Resource status changed')
        .and('not.contain', 'Experiment created');

      // DISABLE AND ENABLE
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name).find('[data-cy="webhook-toggle"]').click();
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name).should('contain', 'Disabled');
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name).find('[data-cy="webhook-toggle"]').click();
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name).should('contain', 'Enabled');

      // DELETE
      cy.get('@webhooks').contains('[data-cy="webhook-row"]', name).find('[data-cy="webhook-delete"]').click();
      cy.get('@webhooks').should('not.contain', name);
    });
  });

  it('loads the webhooks of a team on sysconfig only when they are opened', () => {
    cy.intercept('GET', '/api/v2/teams/*/webhooks').as('teamWebhooks');
    cy.visit('/sysconfig.php?tab=2');
    cy.get('[data-cy="webhooks-team-1"]').as('webhooks').should('be.empty');
    cy.get('[data-cy="webhooks-team-1-toggle"]').click();
    cy.wait('@teamWebhooks').its('request.url').should('contain', 'teams/1/webhooks');
    cy.get('@webhooks').find('[data-cy="webhook-add"]').should('be.visible');
    cy.get('@teamWebhooks.all').should('have.length', 1);
  });

  it('does not filter the webhooks along with the teams', () => {
    cy.intercept('GET', '/api/v2/teams/1/webhooks', [{ id: 1, name: 'Target', ...webhook }]);
    cy.visit('/sysconfig.php?tab=2');
    cy.get('[data-cy="webhooks-team-1-toggle"]').click();
    cy.get('[data-cy="webhook-row"]').should('be.visible');
    cy.get('[data-cy="filter-teamsTableBody"]').type('alpha');
    cy.get('[data-cy="webhooks-team-2"]').should('not.be.visible');
    cy.get('[data-cy="webhook-row"]').should('be.visible');
  });

  it('creates only one webhook when the form is submitted twice', () => {
    cy.intercept('POST', '/api/v2/users/me/webhooks', { statusCode: 201, headers: { location: '/api/v2/users/me/webhooks/1' }, delay: 200 }).as('create');
    cy.intercept('GET', '/api/v2/users/me/webhooks/1', { id: 1, secret: 'abc' });
    cy.visit(userWebhooksPage);
    cy.get('[data-cy="webhook-add"]').click();
    cy.get('[data-cy="webhook-url"]').type('https://example.org/twice');
    cy.get('[data-cy="webhook-event-item.created"]').check();
    cy.get('[data-cy="webhook-form"]').then($form => {
      const form = $form[0] as HTMLFormElement;
      form.requestSubmit();
      form.requestSubmit();
    });
    cy.get('[data-cy="webhook-form"]').should('not.exist');
    cy.get('@create.all').should('have.length', 1);
  });

  it('keeps the form opened while another one is being saved', () => {
    cy.intercept('GET', '/api/v2/users/me/webhooks', [{ id: 1, name: 'First', ...webhook }, { id: 2, name: 'Second', ...webhook }]).as('list');
    cy.intercept('PATCH', '/api/v2/users/me/webhooks/1', { delay: 500, body: {} }).as('save');
    cy.visit(userWebhooksPage);
    cy.wait('@list');
    cy.contains('[data-cy="webhook-row"]', 'First').find('[data-cy="webhook-edit"]').click();
    cy.get('[data-cy="webhook-save"]').click();
    cy.contains('[data-cy="webhook-row"]', 'Second').find('[data-cy="webhook-edit"]').click();
    cy.wait('@save');
    cy.wait('@list');
    cy.get('[data-cy="webhook-name"]').should('have.value', 'Second');
    // closing a form gives the focus back to the button that opened it
    cy.get('[data-cy="webhook-cancel"]').click();
    cy.contains('[data-cy="webhook-row"]', 'Second').find('[data-cy="webhook-edit"]').should('have.focus');
  });

  it('keeps what was typed when the form is opened again while the previous one is being saved', () => {
    cy.intercept('GET', '/api/v2/users/me/webhooks', [{ id: 1, name: 'First', ...webhook }]).as('list');
    cy.intercept('PATCH', '/api/v2/users/me/webhooks/1', { delay: 1000, body: {} }).as('save');
    cy.visit(userWebhooksPage);
    cy.wait('@list');
    cy.get('[data-cy="webhook-edit"]').click();
    cy.get('[data-cy="webhook-save"]').click();
    cy.get('[data-cy="webhook-cancel"]').click();
    cy.get('[data-cy="webhook-edit"]').click();
    cy.get('[data-cy="webhook-name"]').type(' again');
    cy.wait('@save');
    // the list is requested once the save is dealt with
    cy.wait('@list');
    cy.get('[data-cy="webhook-name"]').should('have.value', 'First again');
  });

  it('shows why a webhook was disabled', () => {
    cy.intercept('GET', '/api/v2/users/me/webhooks', [{
      id: 1,
      name: 'Broken target',
      url: 'https://example.org/broken',
      events: ['item.updated'],
      enabled: 0,
      consecutive_failures: 10,
      last_error: 'target answered 500',
      disabled_at: '2026-09-22 15:26:54',
    }]);
    cy.visit(userWebhooksPage);
    cy.contains('[data-cy="webhook-row"]', 'Broken target')
      .should('contain', 'Disabled after repeated failures')
      .and('contain', 'Consecutive failures: 10')
      .and('contain', 'target answered 500')
      .and('contain', 'Enable');
  });
});
