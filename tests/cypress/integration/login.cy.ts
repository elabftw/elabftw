describe('Login page', () => {
  beforeEach(() => {
  });

  it ('does not show Safari warning on non-Safari browsers', () => {
    cy.visit('/login.php');
    cy.get('#safariWarning').should('exist');
    cy.get('#safariWarning').should('have.attr', 'hidden');
  });

  it ('does not show logout message on the first time', () => {
    cy.visit('/login.php');
    cy.get('#logoutMessage').should('exist').should('have.attr', 'hidden');
  });

  it('sets auth cookie when logging in via form submission', () => {
    const email = 'toto@yopmail.com';
    const password = 'totototototo';

    cy.visit('/login.php');

    cy.htmlvalidate();

    cy.get('input[id=email]').type(email);

    // {enter} causes the form to submit
    cy.get('input[name=password]').type(`${password}{enter}`);
    // auth cookies should be present
    cy.getCookie('token').should('exist').then(cookie => {
      expect(cookie.value).to.match(/^[0-9a-fA-F]{32}$/);
    });
    cy.getCookie('token_team').should('exist').then(cookie => {
      expect(cookie.value).to.eq('1');
    });
    cy.getCookie('devicetoken').should('exist');
    // UI should reflect this user being logged in
    cy.get('.dropdown-header').should('contain', 'Toto');
  });

  function fillEmailAddress(email: string): void {
    cy.visit('/login.php');
    cy.intercept('/app/controllers/ResetPasswordController.php').as('ResetPasswordController');
    cy.intercept('/login.php').as('login');
    cy.get('[data-target="resetModal"]').click();
    cy.get('[placeholder="Enter your email address"]').should('be.visible').wait(500).type(email);
    cy.wait(['@ResetPasswordController', '@login']);
  }

  const answer = 'If the account exists, an email has been sent.';

  it('resets password of non-existing user', () => {
    fillEmailAddress('does.not@exist.com{enter}');
    cy.get('div.alert.alert-success').should('contain', answer);
  });

  it('resets password of existing user', () => {
    fillEmailAddress('toto@yopmail.com{enter}');
    cy.get('div.alert.alert-success').should('contain', answer);
  });

  it ('keeps anonymous user logged in after denied page access', () => {
    cy.visit('/login.php');
    cy.get('#backToTopButton').should('not.exist');
    cy.get('#anon-login').should('exist');
    cy.get('#anon_login_select').select(0);
    cy.get('#anon-login button[type="submit"]').click();
    cy.location('pathname').should('eq', '/experiments.php');
    cy.get('#workspace-sidebar').should('be.visible').and('have.attr', 'data-initialized', 'true');
    cy.get('.sidebar-full-logo').its('0.naturalWidth').should('be.gt', 0);
    cy.get('.sidebar-compact-logo').its('0.naturalWidth').should('be.gt', 0);
    cy.get('#sidebar-create-button, #sidebar-pinned-items, #sidepanel-buttons, #createModal, .sidebar-pin').should('not.exist');
    cy.get('#navToolsDropdown, #navTeamDropdown, #navDataDropdown, #workspace-sidebar a[href="scheduler.php"]').should('not.exist');
    cy.get('#navExperimentsDropdown').should('be.visible');
    cy.get('#navResourcesDropdown').click().should('have.attr', 'aria-expanded', 'true');
    cy.get('#workspace-sidebar a[href="templates.php"], #workspace-sidebar a[href="resources-templates.php"]').should('not.exist');
    cy.get('#navbarDropdown').should('be.visible');
    cy.htmlvalidate();
    cy.viewport(390, 844);
    cy.get('#main-navbar .navbar-toggler').click();
    cy.get('#workspace-drawer').should('have.attr', 'open');
    cy.get('.sidebar-close').click();
    cy.get('#workspace-drawer').should('not.have.attr', 'open');

    cy.request({
      url: '/scheduler.php',
      failOnStatusCode: false,
      followRedirect: false,
    }).its('status').should('eq', 403);
    cy.getCookie('kickreason').should('not.exist');

    cy.visit('/scheduler.php', { failOnStatusCode: false });
    cy.location('pathname').should('eq', '/scheduler.php');
    cy.contains('Authentication required');
    cy.visit('/experiments.php');
    cy.location('pathname').should('eq', '/experiments.php');
    cy.request('/app/logout.php');
  });
});
