interface SortableJquery {
  sortable(method: 'option', option: 'update'): unknown;
}

type AppJquery = (element: HTMLElement) => SortableJquery;
type SortableUpdate = (this: HTMLElement) => void;

describe('Upload groups', () => {
  const defaultGroupName = 'Default group';
  beforeEach(() => {
    cy.login();
    // Keep this test deterministic: grouped grid is the starting layout.
    cy.request({
      method: 'PATCH',
      url: '/api/v2/users/me',
      body: {uploads_layout: 1},
    });
  });

  const createExperiment = (): Cypress.Chainable<number> => {
    return cy.request({
      method: 'POST',
      url: '/api/v2/experiments',
      body: {title: `Cypress upload groups ${Date.now()}`},
    }).then(response => {
      expect(response.status).to.eq(201);
      return cy.extractIdFromLocation(response);
    });
  };

  const createUpload = (entityId: number, name: string, content: string): Cypress.Chainable<number> => {
    return cy.request({
      method: 'POST',
      url: `/api/v2/experiments/${entityId}/uploads`,
      body: {
        action: 'createfromstring',
        file_type: 'json',
        real_name: name,
        content,
      },
    }).then(response => {
      expect(response.status).to.eq(201);
      return cy.extractIdFromLocation(response);
    });
  };

  const createUploadGroup = (title: string): Cypress.Chainable<number> => {
    cy.get('[data-action="toggle-next"][data-toggle-target="addUploadGroupForm"]').click();
    cy.get('#addUploadGroupForm').should('be.visible').find('input[name="title"]').type(title);
    cy.get('#addUploadGroupForm [data-action="create-upload-group"]').click();

    return cy.contains('.upload-group-title', title)
      .should('be.visible')
      .closest('.upload-group')
      .invoke('attr', 'data-groupid')
      .then(groupId => {
        if (!groupId) {
          throw new Error(`Could not find upload group id for ${title}.`);
        }
        return Number(groupId);
      });
  };

  const triggerSortableUpdate = (container: HTMLElement, requestAlias: `@${string}`): void => {
    const groupsBeforeReload = container.ownerDocument.querySelector('.upload-groups-sortable');
    if (!groupsBeforeReload) {
      throw new Error('Could not find upload groups before reloading.');
    }
    const tiles = container.ownerDocument.querySelectorAll<HTMLElement>('[data-cy="upload-grid-item"]');
    const uploadIds = new Set(Array.from(tiles, item => Number(item.dataset.uploadItem)));
    const appWindow = container.ownerDocument.defaultView as Window & { $: AppJquery };
    const update = appWindow.$(container).sortable('option', 'update');
    if (typeof update !== 'function') {
      throw new Error('Upload sortable update callback is not initialized.');
    }
    (update as SortableUpdate).call(container);

    // The helpers move nodes immediately, so existence/order assertions can pass
    // before reloadUploads() finishes. Wait for the fragment to be replaced after
    // every update to keep refreshes from overlapping and closing action menus.
    cy.wait(requestAlias).then(({request, response}) => {
      expect(response?.statusCode).to.eq(200);
      if (requestAlias === '@updateUploadOrdering') {
        const body = typeof request.body === 'string' ? JSON.parse(request.body) : request.body;
        const groups: {upload_ids: number[]}[] = body.grouped_ordering;
        const ids = groups.flatMap(group => group.upload_ids);
        expect(ids).to.have.members(Array.from(uploadIds));
      }
    });
    cy.get('.upload-groups-sortable').should($groupsAfterReload => {
      expect($groupsAfterReload[0]).not.to.eq(groupsBeforeReload);
    });
  };

  const moveUploadToGroup = (uploadId: number, groupId: number): void => {
    cy.get(`#uploadDiv_${uploadId}`).then($upload => {
      cy.get(`.uploads-sortable[data-groupid="${groupId}"]`).then($target => {
        // Drag helpers can still be in the grid when a cross-group update is queued.
        const helper = $upload[0].cloneNode(true) as HTMLElement;
        // Keep the original ID so only the helper class excludes this duplicate.
        helper.classList.add('ui-sortable-helper');
        $target[0].append($upload[0], helper);
        triggerSortableUpdate($target[0], '@updateUploadOrdering');
      });
    });
  };

  const moveGroupToTop = (groupId: number): void => {
    cy.get('.upload-groups-sortable').then($container => {
      const group = $container[0].querySelector(`#upload_group_${groupId}`);
      if (!group) {
        throw new Error(`Could not find upload group ${groupId}.`);
      }
      $container[0].prepend(group);
      triggerSortableUpdate($container[0], '@updateUploadGroupOrdering');
    });
  };

  it('organizes attachments in groups and keeps grouped behavior across layouts', () => {
    createExperiment().then(entityId => {
      createUpload(entityId, 'first.json', '{"upload":1}').then(firstUploadId => {
        createUpload(entityId, 'second.json', '{"upload":2}').then(secondUploadId => {
          cy.visit(`/experiments.php?mode=edit&id=${entityId}`);

          createUploadGroup('Raw data').then(rawGroupId => {
            // Creating the first named group reveals the ungrouped attachments in Default group
            cy.get('#upload_group_body_default')
              .closest('.upload-group')
              .should('contain.text', defaultGroupName);

            createUploadGroup('Processed data').then(processedGroupId => {
              cy.intercept('PATCH', `**/api/v2/experiments/${entityId}/uploads`).as('updateUploadOrdering');
              cy.intercept('PATCH', `**/api/v2/experiments/${entityId}/upload_groups`).as('updateUploadGroupOrdering');

              moveUploadToGroup(firstUploadId, rawGroupId);
              cy.get(`#upload_group_${rawGroupId} #uploadDiv_${firstUploadId}`).should('exist');

              moveUploadToGroup(secondUploadId, processedGroupId);
              cy.get(`#upload_group_${processedGroupId} #uploadDiv_${secondUploadId}`).should('exist');

              // Reordering attachments must not reopen another collapsed group
              cy.get(`[data-toggle-target="upload_group_body_${processedGroupId}"]`).click();
              cy.get(`#upload_group_body_${processedGroupId}`).should('not.be.visible');
              cy.get(`#upload_group_${rawGroupId} .uploads-sortable`).then($container => {
                triggerSortableUpdate($container[0], '@updateUploadOrdering');
              });
              cy.get(`#upload_group_body_${processedGroupId}`).should('not.be.visible');

              // Default group disappears once no attachment is left ungrouped.
              cy.get('#upload_group_body_default').should('not.exist');

              // The action menu must escape the group card instead of being clipped by it.
              cy.get(`#upload_group_${rawGroupId}`)
                .should('have.css', 'overflow', 'visible');
              cy.get(`#upload_group_${rawGroupId} #uploadDiv_${firstUploadId} .dropdown > [data-toggle="dropdown"]`)
                .click();
              cy.get(`#upload_group_${rawGroupId} #uploadDiv_${firstUploadId} .dropdown-menu`)
                .should('be.visible')
                .contains('button', 'Delete')
                .should('be.visible');
              cy.get('body').click(0, 0);

              // Duplicating an attachment keeps the duplicate in the same group.
              cy.get(`#upload_group_${rawGroupId} #uploadDiv_${firstUploadId} .dropdown > [data-toggle="dropdown"]`)
                .click();
              cy.get(`#upload_group_${rawGroupId} #uploadDiv_${firstUploadId} [data-action="duplicate-upload"]`).click();
              cy.get(`#upload_group_${rawGroupId} .uploads-sortable > .countable`).should('have.length', 2);

              // Files uploaded from a group are assigned directly to that group
              cy.intercept('POST', `**/api/v2/experiments/${entityId}/uploads`).as('uploadToGroup');
              cy.get(`#upload_group_${rawGroupId} [data-action="upload-file-to-group"]`).click();
              cy.get(`#upload_group_file_${rawGroupId}`)
                .selectFile('tests/_data/example.png', {force: true});
              cy.wait('@uploadToGroup').its('response.statusCode').should('eq', 201);
              cy.get(`#upload_group_${rawGroupId}`).should('contain.text', 'example.png');
              cy.get(`#upload_group_body_${processedGroupId}`).should('not.be.visible');

              // Group titles remain editable.
              cy.get(`#upload_group_${rawGroupId} .upload-group-title`).click();
              cy.get(`#upload_group_${rawGroupId} .step-group-header input.form-control[type="text"]`)
                .should('be.visible')
                .clear().type('Contracts');
              cy.get(`#upload_group_${rawGroupId}`).contains('button', 'Save').click();
              cy.get(`#upload_group_${rawGroupId} .upload-group-title`).should('have.text', 'Contracts');

              // Group reordering uses the same sortable callback as a real drag operation.
              moveGroupToTop(processedGroupId);
              cy.get('.upload-groups-sortable > .upload-group[data-groupid]')
                .first()
                .should('have.attr', 'data-groupid', String(processedGroupId));

              // New attachments still land in Default group while named groups exist.
              createUpload(entityId, 'general.json', '{"upload":3}').then(generalUploadId => {
                cy.reload();
                cy.get('#upload_group_body_default')
                  .should('exist')
                  .find(`#uploadDiv_${generalUploadId}`)
                  .should('exist');
                cy.get('#upload_group_body_default')
                  .closest('.upload-group')
                  .should('contain.text', defaultGroupName);

                // Grouping survives switching to the table layout.
                cy.get('[data-action="toggle-uploads-layout"]').click();
                cy.get(`#upload_group_${processedGroupId} tbody.uploads-sortable #uploadDiv_${secondUploadId}`)
                  .should('exist');
                cy.get(`#upload_group_${rawGroupId} tbody.uploads-sortable #uploadDiv_${firstUploadId}`)
                  .should('exist');

                // Deleting a group returns its attachments to Default group
                cy.on('window:confirm', () => true);
                cy.get(`#upload_group_${rawGroupId} [data-action="destroy-upload-group"]`).click();
                cy.get(`#upload_group_${rawGroupId}`).should('not.exist');
                cy.get('#upload_group_body_default')
                  .closest('.upload-group')
                  .should('contain.text', defaultGroupName);
                cy.get('#upload_group_body_default').find(`#uploadDiv_${firstUploadId}`).should('exist');

                // Removing the last named group falls back to the original flat uploads UI.
                cy.get(`#upload_group_${processedGroupId} [data-action="destroy-upload-group"]`).click();
                cy.get('.upload-group[data-groupid]').should('not.exist');
                cy.get('#uploadsTable').find(`#uploadDiv_${firstUploadId}`).should('exist');
                cy.get('#uploadsTable').find(`#uploadDiv_${secondUploadId}`).should('exist');
                cy.get('#uploadsTable').find(`#uploadDiv_${generalUploadId}`).should('exist');

                cy.request({method: 'DELETE', url: `/api/v2/experiments/${entityId}`});
              });
            });
          });
        });
      });
    });
  });

  it('moves a rectangular selection into a collapsed group and back from the list', () => {
    createExperiment().then(entityId => {
      createUpload(entityId, 'first.json', '{}').then(first => {
        createUpload(entityId, 'second.json', '{}').then(second => {
          cy.visit(`/experiments.php?mode=edit&id=${entityId}`);
          createUploadGroup('Results').then(groupId => {
            const group = `[data-cy="upload-group-body-${groupId}"]`;
            cy.get(`[data-cy="toggle-upload-group-${groupId}"]`).click();

            cy.get('[data-cy="ungrouped-upload-grid"]').scrollIntoView().then($grid => {
              const grid = $grid[0];
              const win = grid.ownerDocument.defaultView as Window & typeof globalThis;
              const boundary = grid.getBoundingClientRect();
              // Creation order need not match the visual order of the tiles.
              const tiles = Array.from(grid.querySelectorAll('[data-cy="upload-grid-item"]'), tile => tile.getBoundingClientRect());
              expect(tiles).to.have.length(2);
              const right = Math.max(...tiles.map(tile => tile.right)) - 1;
              const bottom = Math.max(...tiles.map(tile => tile.bottom)) - 1;
              // Synthetic pointer events have no browser pointer capture to acquire.
              cy.stub(grid, 'setPointerCapture');
              function send(type: string, clientX: number, clientY: number): void {
                grid.dispatchEvent(new win.PointerEvent(type, {
                  bubbles: true, view: win, pointerType: 'mouse', pointerId: 1, clientX, clientY,
                }));
              }
              send('pointerdown', boundary.left + 1, boundary.top + 1);
              send('pointermove', right, bottom);
              send('pointerup', right, bottom);
            });

            cy.get('[data-cy="upload-selection-toolbar"]').should('contain.text', '2 files selected')
              .contains('button', 'Move to').click();
            cy.get(`[data-action="move-upload-selection"][data-groupid="${groupId}"]`).click();
            cy.get(group).should('not.be.visible').find('[data-upload-item]').should('have.length', 2);
            cy.get('[data-action="toggle-uploads-layout"]').click();
            cy.get(`${group} tbody`).should('exist');
            cy.get(`[data-cy="toggle-upload-group-${groupId}"]`).click();
            cy.get(`[data-upload-checkbox="${first}"]`).check();
            cy.get(`[data-upload-checkbox="${second}"]`).check();
            cy.get('[data-cy="upload-selection-toolbar"]').contains('button', 'Move to').click();
            cy.get('[data-action="move-upload-selection"][data-groupid=""]').click();
            cy.get('[data-cy="upload-group-body-default"] [data-upload-item]').should('have.length', 2);
            cy.request('DELETE', `/api/v2/experiments/${entityId}`);
          });
        });
      });
    });
  });

  it('archives, restores and deletes selected files on an entry without groups', () => {
    createExperiment().then(entityId => {
      createUpload(entityId, 'first.json', '{}');
      createUpload(entityId, 'second.json', '{}');
      cy.visit(`/experiments.php?mode=edit&id=${entityId}`);

      const checkBoth = () => cy.get('[data-upload-checkbox]').should('have.length', 2).check({force: true});
      const openActions = () => cy.get('[data-upload-batch-menu]').contains('button', 'Actions').click();

      checkBoth();
      openActions();
      cy.get('[data-action="set-selected-uploads-state"][data-upload-state="2"]').click();
      cy.get('[data-upload-item]').should('not.exist');

      cy.get('[data-action="toggle-uploads-show-archived"]').click();
      checkBoth();
      cy.get('[data-upload-checkbox]').each(input => {
        cy.wrap(input).should('have.attr', 'data-upload-state', '2');
      });
      openActions();
      cy.get('[data-action="set-selected-uploads-state"][data-upload-state="1"]').click();
      cy.get('[data-upload-checkbox]').first().should('have.attr', 'data-upload-state', '1');

      cy.on('window:confirm', message => {
        expect(message).to.eq('Delete 2 selected files?');
        return true;
      });
      checkBoth();
      openActions();
      cy.get('[data-action="delete-selected-uploads"]').click();
      cy.get('[data-upload-item]').should('not.exist');
      cy.request('DELETE', `/api/v2/experiments/${entityId}`);
    });
  });
});
