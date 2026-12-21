describe('UCP', () => {
  beforeEach(() => {
    cy.login();
  });

  it('Show UCP page', () => {
    cy.visit('/ucp.php');
    cy.get('h1#pageTitle').should('have.text', 'Settings');
    cy.get('#loading-spinner').should('not.exist');
    cy.htmlvalidate();

    for (let i = 1; i <= 5; i++) {
      cy.visit(`/ucp.php?tab=${i}`);
      cy.get(`[data-tabtarget="${i}"]`).should('have.class', 'selected');
      cy.get('#loading-spinner').should('not.exist');
    }
  });

  it('Register a security key after a refresh of the page', function() {
    // the virtual authenticator needs the Chrome DevTools Protocol
    if (Cypress.browser.family !== 'chromium') {
      this.skip();
    }
    // it answers navigator.credentials like a USB security key that is touched right away
    cy.wrap(Cypress.automation('remote:debugger:protocol', { command: 'WebAuthn.enable', params: {} }));
    cy.wrap(Cypress.automation('remote:debugger:protocol', {
      command: 'WebAuthn.addVirtualAuthenticator',
      params: {
        options: {
          protocol: 'ctap2',
          transport: 'usb',
          hasResidentKey: false,
          hasUserVerification: false,
          automaticPresenceSimulation: true,
        },
      },
    }));
    cy.visit('/ucp.php?tab=2');
    cy.get('#loading-spinner').should('not.exist');
    // parts of the page are refreshed by fetching it again (e.g. after creating an API key): this must not break the registration
    cy.request('/ucp.php?tab=2');
    cy.get('#key-confirm').type('totototototo', { log: false });
    cy.get('#ucp-webauthn form').submit();
    cy.get('#webauthn_name').type('Cypress key');
    cy.get('[data-webauthn-context="settings"]').click();
    cy.get('#ucp-webauthn').should('contain', 'Cypress key');
    cy.get('#ucp-webauthn').find('input[name="webauthn_delete"]').should('not.exist');
    cy.get('[data-webauthn-context="confirm-key-change"]').click();
    // remove it so the test can run again
    cy.get('#ucp-webauthn').contains('tr', 'Cypress key').find('button[type="submit"]').click();
    cy.get('#ucp-webauthn').should('not.contain', 'Cypress key');
  });
});
