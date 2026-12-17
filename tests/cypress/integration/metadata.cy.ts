describe('Metadata Extra fields', () => {
  beforeEach(() => {
    cy.login();
  });

  it('Create and edit metadata in an experiment', () => {
    cy.createEntity();
    cy.addTextMetadataField('Raw data URL');
    cy.removeMetadataField();
    cy.addUserMetadataField('Owner', 'Titi');
  });

  it('Preserves apostrophes in custom field names', () => {
    cy.createEntity();
    cy.addTextMetadataField('l\'appartement');
  });

  it('Keeps multi-value labels paired after deleting a row', () => {
    const fieldName = 'Checks';
    const metadata = JSON.stringify({
      extra_fields: {
        [fieldName]: {
          type: 'text',
          allow_multi_values: true,
          value: ['A', 'B'],
          value_labels: ['labelA', 'labelB'],
        },
      },
    });

    cy.request({
      method: 'POST',
      url: '/api/v2/experiments',
      body: { title: `Cypress labeled values ${Date.now()}` },
    }).then(createResponse => {
      expect(createResponse.status).to.eq(201);
      cy.extractIdFromLocation(createResponse).then(experimentId => {
        cy.request({
          method: 'PATCH',
          url: `/api/v2/experiments/${experimentId}`,
          body: { metadata },
        }).its('status').should('eq', 200);

        cy.visit(`/experiments.php?mode=edit&id=${experimentId}`);
        const holder = `[data-purpose="multi-value-holder"][data-field="${fieldName}"]`;

        cy.get(`${holder} [data-purpose="multi-value-row"]`).should('have.length', 2);
        cy.intercept('GET', `**/api/v2/experiments/${experimentId}`).as('readMetadata');
        cy.intercept('PATCH', `**/api/v2/experiments/${experimentId}`).as('saveMetadata');
        cy.get(`${holder} [data-purpose="multi-value-row"]`).first().find('button').click();
        cy.wait('@saveMetadata').then(interception => {
          expect(interception.response?.statusCode).to.eq(200);
          expect(interception.request.body.action).to.eq('updatemetadatafield');
          expect(interception.request.body[fieldName]).to.deep.eq({
            value: ['B'],
            value_labels: ['labelB'],
          });
        });
        cy.wait('@readMetadata').its('response.statusCode').should('eq', 200);

        cy.reload();
        cy.get(`${holder} [data-purpose="multi-value-row"]`).should('have.length', 1)
          .first().within(() => {
            cy.get('textarea').should('have.value', 'B');
            cy.get('[data-purpose="value-label"]').should('have.value', 'labelB');
          });
      });
    });
  });

  it('Creates, edits and clears value labels without replacing other fields', () => {
    cy.request('POST', '/api/v2/experiments', { title: `Cypress editable labels ${Date.now()}` }).then(response => {
      cy.extractIdFromLocation(response).then(id => {
        const url = `/api/v2/experiments/${id}`;
        cy.request('PATCH', url, { metadata: JSON.stringify({ extra_fields: {
          Numbers: { type: 'number', allow_multi_values: true, value: ['1', '2'], unit: 'mg' },
          Untouched: { value: 'before' },
          Readonly: { type: 'text', allow_multi_values: true, value: ['R'], value_labels: ['locked'], readonly: true },
          Checkboxes: { type: 'checkbox', allow_multi_values: true, value: ['on', 'off'] },
        } }) });
        cy.visit(`/experiments.php?mode=edit&id=${id}`);
        const labels = '[data-purpose="multi-value-holder"][data-field="Numbers"] input[data-purpose="value-label"]';
        cy.get(labels).should('have.length', 2);
        cy.get('[data-purpose="multi-value-holder"][data-field="Readonly"]').within(() => {
          cy.get('input[data-purpose="value-label"], button').should('not.exist');
          cy.get('[data-purpose="value-label"]').should('have.text', 'locked');
          cy.get('textarea').should('have.attr', 'readonly');
        });
        cy.get('[data-purpose="multi-value-holder"][data-field="Checkboxes"] [data-purpose="multi-value-row"]').then($rows => {
          const checkbox = $rows[0].querySelector('input[type="checkbox"]').getBoundingClientRect();
          const nextLabel = $rows[1].querySelector('[data-purpose="value-label"]').getBoundingClientRect();
          expect(checkbox.bottom).to.be.at.most(nextLabel.top);
        });
        // Simulate a different field being saved after this page was loaded.
        cy.request('PATCH', url, { action: 'updatemetadatafield', Untouched: 'after' });
        let awaitingLabelRefresh = false;
        cy.intercept('PATCH', `**${url}`, request => {
          if (request.body.action === 'updatemetadatafield' && request.body.Numbers) {
            request.alias = 'saveLabel';
            awaitingLabelRefresh = true;
          }
        });
        cy.intercept('GET', `**${url}`, request => {
          if (awaitingLabelRefresh) {
            request.alias = 'readLabelMetadata';
            awaitingLabelRefresh = false;
          }
        });
        const checkSaved = (expected: string[]|null) => {
          cy.wait('@saveLabel').then(interception => {
            expect(interception.response?.statusCode).to.eq(200);
            expect(interception.request.body).to.deep.eq({
              action: 'updatemetadatafield', Numbers: { value: ['1', '2'], value_labels: expected },
            });
          });
          // The save also refreshes the JSON editor; finish that read before reloading.
          cy.wait('@readLabelMetadata').its('response.statusCode').should('eq', 200);
          cy.request(url).then(saved => {
            const fields = JSON.parse(saved.body.metadata).extra_fields;
            expect(fields.Numbers.value_labels ?? null).to.deep.eq(expected);
            expect(fields.Numbers.unit).to.eq('mg');
            expect(fields.Untouched.value).to.eq('after');
          });
        };
        cy.get(labels).first().type('initial').blur();
        checkSaved(['initial', '']);
        cy.reload();
        cy.get(labels).first().should('have.value', 'initial').clear().type('<img src=x onerror=alert(1)>').blur();
        checkSaved(['<img src=x onerror=alert(1)>', '']);
        cy.reload();
        cy.get(labels).first().should('have.value', '<img src=x onerror=alert(1)>');
        cy.get('#metadataDiv img').should('not.exist');
        cy.get(labels).first().clear().blur();
        checkSaved(null);
        cy.reload();
        cy.get(labels).first().should('have.value', '');
      });
    });
  });

  it('Highlights empty required dropdown and radio fields', () => {
    const metadata = JSON.stringify({
      extra_fields: {
        'Required radio': {
          type: 'radio',
          options: ['x', 'y'],
          value: '',
          required: true,
        },
        'Required dropdown': {
          type: 'select',
          options: ['x', 'y'],
          value: '',
          required: true,
        },
        'Optional radio': {
          type: 'radio',
          options: ['x', 'y'],
          value: '',
          required: false,
        },
        'Optional dropdown': {
          type: 'select',
          options: ['x', 'y'],
          value: '',
          required: false,
        },
      },
    });

    cy.request({
      method: 'POST',
      url: '/api/v2/experiments',
      body: { title: `Cypress required fields ${Date.now()}` },
    }).then(createResponse => {
      expect(createResponse.status).to.eq(201);
      cy.extractIdFromLocation(createResponse).then(experimentId => {
        cy.request({
          method: 'PATCH',
          url: `/api/v2/experiments/${experimentId}`,
          body: { metadata },
        }).its('status').should('eq', 200);

        cy.visit(`/experiments.php?mode=edit&id=${experimentId}`);
        const radios = '#metadataDiv input[type="radio"][data-field="Required radio"]';
        const dropdown = '#metadataDiv select[data-field="Required dropdown"]';

        // empty required fields are invalid, which the stylesheet highlights
        cy.get(radios).should('have.length', 2).each(radio => {
          cy.wrap(radio).should('have.attr', 'required');
          cy.wrap(radio).should('match', ':invalid');
        });
        cy.get(dropdown).should('match', ':invalid');

        // required: false must not make the field required
        cy.get('#metadataDiv input[type="radio"][data-field="Optional radio"]').should('have.length', 2).each(radio => {
          cy.wrap(radio).should('not.have.attr', 'required');
        });
        cy.get('#metadataDiv select[data-field="Optional dropdown"]').should('not.have.attr', 'required');

        // choosing an option makes the whole radio group valid
        cy.get(`${radios}[value="x"]`).check();
        cy.get(`${radios}:invalid`).should('have.length', 0);
      });
    });
  });

  it('Creates a dropdown field with an empty value from the builder', () => {
    const fieldName = 'Empty dropdown';
    cy.createEntity();
    cy.get('[data-cy="addMetadataField"]').first().click();
    cy.get('#fieldBuilderModal').should('be.visible');
    cy.get('#newFieldTypeSelect').select('select');
    cy.get('#newFieldKeyInput').wait(500).type(fieldName);
    cy.get('#choicesInputDiv input').eq(0).type('x');
    cy.get('#choicesInputDiv input').eq(1).type('y');
    // the switch input is visually hidden by the slider
    cy.get('#newFieldEmptyValueCheckbox').check({ force: true });
    cy.get('[data-action="save-new-field"]').click();
    cy.get('.overlay').first().should('be.visible').should('contain', 'Saved');
    // no option selected: jQuery val() gives null, so check the DOM property
    cy.get(`#metadataDiv select[data-field="${fieldName}"]`).should('have.prop', 'value', '');
  });

  it('creates a group independently and moves fields without losing values', () => {
    cy.createEntity();
    cy.get('[data-action="metadata-add-group"]').click();
    cy.get('#metadataGroupName').should('be.focused').type('Storage');
    cy.get('#metadataGroupForm [type="submit"]').click();
    cy.get('[data-metadata-group="1"]').should('contain', 'Storage');
    cy.reload();

    cy.get('[data-metadata-group="1"]').within(() => {
      cy.contains('No fields in this group yet.').should('be.visible');
      cy.get('[data-cy="addMetadataField"]').click();
    });
    cy.get('#newFieldGroupSelect').should('have.value', '1');
    cy.get('#newFieldKeyInput').type('Temperature');
    cy.get('#newFieldTypeSelect').select('number');
    cy.get('#newFieldNumberValueInput').type('25');
    cy.get('[data-action="save-new-field"]').click();

    const row = '[data-name="Temperature"]';
    cy.get(`[data-metadata-group="1"] ${row} input[data-field="Temperature"]`).should('have.value', '25');
    cy.get(`${row} [data-toggle="dropdown"]`).click();
    cy.get(`${row} [data-action="metadata-move-field"]`).click();
    cy.get('#metadataMoveForm [type="submit"]').click();
    cy.get(`[data-metadata-group="-1"] ${row} input[data-field="Temperature"]`).should('have.value', '25');
    cy.reload();
    cy.get(`[data-metadata-group="-1"] ${row}`).should('exist');
    cy.get('[data-metadata-group="1"]').should('contain', 'Storage');
  });

  it('drags a named group past multiple groups and keeps its fields', () => {
    cy.request('POST', '/api/v2/experiments', {title: `Cypress metadata group order ${Date.now()}`})
      .then(response => cy.extractIdFromLocation(response)).then(id => {
        cy.request('PATCH', `/api/v2/experiments/${id}`, {
          metadata: JSON.stringify({
            elabftw: {extra_fields_groups: [
              {id: 1, name: 'Storage'},
              {id: 2, name: 'Analysis'},
              {id: 3, name: 'Quality'},
              {id: 4, name: 'Review'},
            ]},
            extra_fields: {Temperature: {type: 'number', value: '25', group_id: 1}},
          }),
        });
        cy.visit(`/experiments.php?mode=edit&id=${id}`);
        cy.get('[data-metadata-group="1"] .metadata-group-grip').should('be.visible').then($grip => {
          const grip = $grip[0];
          const doc = grip.ownerDocument;
          const win = doc.defaultView as Window & typeof globalThis;
          const target = doc.querySelector<HTMLElement>('[data-metadata-group="4"]');
          const bounds = target.getBoundingClientRect();
          const dataTransfer = new win.DataTransfer();
          grip.dispatchEvent(new win.DragEvent('dragstart', {bubbles: true, dataTransfer}));
          target.dispatchEvent(new win.DragEvent('drop', {bubbles: true, clientY: bounds.bottom - 1, dataTransfer}));
        });
        const expectOrder = () => cy.get('[data-metadata-group]').should(groups => {
          expect([...groups].map(group => group.dataset.metadataGroup)).to.deep.eq(['-1', '2', '3', '4', '1']);
        });
        expectOrder();
        cy.reload();
        expectOrder();
        cy.get('[data-metadata-group="1"] input[data-field="Temperature"]').should('have.value', '25');
      });
  });
});
