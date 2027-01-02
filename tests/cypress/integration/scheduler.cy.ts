import { DateTime } from 'luxon';

describe('Scheduler', () => {
  beforeEach(() => {
    cy.login();
    cy.request('PATCH', '/api/v2/users/me', { show_weekends: 1 });
  });

  it('Displays the Scheduler page', () => {
    cy.visit('/scheduler.php');
    cy.get('h1#pageTitle').should('have.text', 'Scheduler');
    cy.get('#loading-spinner').should('not.exist');
    cy.htmlvalidate();
  });

  it('Discards cancelled changes to booking hours and approval settings', () => {
    cy.createResource().then(response => cy.extractIdFromLocation(response)).then(itemId => {
      cy.editResource({ itemId, body: { is_bookable: 1, booking_hours: [{ day: 1, start: '08:00', end: '12:00' }] } });
      cy.visit(`/database.php?mode=edit&id=${itemId}`);
      cy.get('[data-cy="booking-settings-btn"]').click();
      const monday = '#bookingHoursDiv [data-weekday="1"]';
      cy.get(`${monday} [data-slot="end"]`).type('13:00');
      cy.get(`${monday} [data-action="booking-hours-add-slot"]`).click();
      cy.get(`${monday} .booking-slot`).should('have.length', 2);
      cy.get('#requiresApprovalSwitch').check({ force: true });
      cy.get('#bookingParamsModal .modal-footer [data-bs-dismiss="modal"]').click();
      cy.get('#bookingParamsModal').should('not.be.visible');
      cy.get('[data-cy="booking-settings-btn"]').click();
      cy.get('#requiresApprovalSwitch').should('not.be.checked');
      cy.get(`${monday} .booking-slot`).should('have.length', 1);
      cy.get(`${monday} [data-slot="end"]`).should('have.value', '12:00');
    });
  });

  it('Books recurring slots for preselected and additional resources', () => {
    const itemIds: number[] = [];
    for (let index = 0; index < 3; index += 1) {
      cy.createResource()
        .then(response => cy.extractIdFromLocation(response))
        .then(itemId => {
          itemIds.push(itemId);
          cy.editResource({ itemId, body: { is_bookable: 1 } });
        });
    }

    const start = DateTime.local().plus({ months: 1 }).startOf('month').plus({ days: 9 }).startOf('week');
    const format = 'yyyy-MM-dd';
    const date = start.toFormat(format);
    const recurrence = { frequency: 'weekly', interval: 3, weekdays: [1, 3], count: 3 };
    const expectedDates = [date, start.plus({ days: 2 }).toFormat(format), start.plus({ weeks: recurrence.interval }).toFormat(format)];
    const comment = 'Cypress recurring booking for selected resources';

    cy.then(() => {
      const [preselectedId, secondId, thirdId] = itemIds;
      cy.request('PATCH', '/api/v2/users/me', { scope_items: 2, scheduler_layout: 0 });
      cy.visit(`/scheduler.php?items[]=${preselectedId}&start=${date}T12:00:00`, {
        onBeforeLoad: win => win.localStorage.setItem('persistent_schedulerRange', 'month'),
      });

      cy.get('#loading-spinner').should('not.exist');
      cy.get('#scopeBtn').should('not.be.visible');
      cy.get('#scopeItemsLocked').should('be.visible')
        .find('button').should('be.disabled')
        .find('i').should('have.class', 'fa-globe');
      cy.get('[data-cy="selectedItemsDisplay"]').should('contain', 'Cypress booked resource');
      cy.get(`#scheduler .fc-daygrid-day[data-date="${date}"] .fc-daygrid-day-frame`).click();

      cy.intercept('POST', '**/api/v2/events/*').as('createBooking');
      cy.get('#itemPickerSelectModal').should('be.visible').within(() => {
        // With a preselected resource, shown.bs.modal focuses the submit button after the transition.
        cy.get('#bookSlotSubmit').should('have.focus');
        cy.get('#bookSlotComment').type(comment);
        cy.get('#bookSlotComment').should('have.value', comment).type('{enter}');
        cy.get('#bookSlotComment').should('have.value', comment);
        cy.get('@createBooking.all').should('have.length', 0);
        cy.get('#bookSlotChips a').should('have.length', 1)
          .and('have.attr', 'href', `database.php?mode=view&id=${preselectedId}`);
        // the category filter sits next to the search, and must not cover it
        cy.get('#bookSlotPicker .ts-wrapper').should(wrapper => {
          const search = wrapper[0].getBoundingClientRect();
          const category = wrapper[0].ownerDocument.getElementById('bookSlotCategory').getBoundingClientRect();
          expect(search.width).to.be.greaterThan(category.width);
          expect(search.right).to.be.at.most(category.left + 1);
        });
        cy.get('#bookSlotPicker .ts-control input').click();
        cy.get(`#bookSlotPicker .ts-dropdown [data-value="${secondId}"]`).click();
        // the dropdown closes after a selection, and a click on the still focused input does not always open it again: a search does
        cy.get('#bookSlotPicker .ts-dropdown').should('not.be.visible');
        cy.get('#bookSlotPicker .ts-control input').type('Cypress booked resource');
        cy.get(`#bookSlotPicker .ts-dropdown [data-value="${thirdId}"]`).click();
        cy.get('#bookSlotChips a').should('have.length', 3);

        cy.get('#schedulerRecurrenceOptions').should('not.be.visible');
        cy.get('#schedulerRecurrenceEnabled').check({ force: true });
        cy.get('#schedulerRecurrenceOptions').should('be.visible');
        cy.get('#schedulerRecurrenceInterval').clear().type(String(recurrence.interval));
        cy.get('#schedulerRecurrenceFrequency').select(recurrence.frequency);
        cy.get('#schedulerRecurrenceWeekly').should('be.visible');
        cy.get('[data-days="start-and-two-days"]').click();
        cy.get('#schedulerRecurrenceEndMode').select('date');
        cy.get('#schedulerRecurrenceCount').should('not.be.visible');
        cy.get('#schedulerRecurrenceUntil').should('be.visible');
        cy.get('#schedulerRecurrenceEndMode').select('count');
        cy.get('#schedulerRecurrenceCount').clear().type(String(recurrence.count));
        cy.get('#bookSlotSubmit').click();
      });

      for (let i = 0; i < itemIds.length; i++) {
        cy.wait('@createBooking').its('request.body.title').should('equal', comment);
      }
      cy.get('#itemPickerSelectModal').should('not.be.visible');

      // the API side of recurrences (creation, cancellation) is in SchedulerTest: check what the modal sent
      for (const itemId of itemIds) {
        // the calendar feed includes the booker's fullname, shown in the event modal
        cy.request('GET', `/api/v2/events?items[]=${itemId}`).then(({ body: events }) => {
          expect(events.map(event => event.start.slice(0, 10))).to.have.members(expectedDates);
          expect(events[0].title_only).to.equal(comment);
          expect(events[0].recurrence_rule).to.deep.equal(recurrence);
          if (itemId === preselectedId) {
            cy.contains('.fc-event', comment).click();
            cy.get('#eventModal').should('be.visible');
            cy.get('#eventModalResourceTitle').should('have.text', events[0].item_title);
            cy.get('#eventModalResourceMeta').should('contain', events[0].fullname);
            cy.get('#eventResourceSelect').should('have.value', String(itemId));

            // None of the Monday/Wednesday occurrences fit the new Saturday-only schedule.
            cy.editResource({ itemId, body: { booking_hours: [{ day: 6, start: '09:00', end: '17:00' }] } });
            cy.intercept('PATCH', '**/api/v2/event/*/recurrences').as('editSeries');
            cy.get('#editScopeRecurrence').check();
            cy.get('#editEventForm #title').clear().type('Updated comment');
            cy.get('[data-action="edit-event"]').click();
            cy.wait('@editSeries').then(({ request, response }) => {
              expect(request.body).to.deep.include({ target: 'title', title: 'Updated comment' });
              expect(request.body).not.to.have.property('start');
              expect(request.body).not.to.have.property('end');
              expect(response?.statusCode).to.equal(200);
            });
          }
        });
      }
    });
  });
});
