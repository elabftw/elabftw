import { DateTime } from 'luxon';

describe('Scheduler', () => {
  beforeEach(() => {
    cy.login();
    // make sure this test suite works during week-ends...
    cy.request('PATCH', '/api/v2/users/me', { show_weekends: 1 });
  });

  it('Displays Scheduler page', () => {
    cy.visit('/scheduler.php');
    cy.get('h1#pageTitle').should('have.text', 'Scheduler');
    cy.get('#loading-spinner').should('not.exist');
    cy.get('#itemPickerSelectModal')
      .find('#schedulerRecurrenceEnabled')
      .should('have.length', 1);
    cy.htmlvalidate();
  });

  it('Books multiple resources selected from the same dropdown', () => {
    const itemIds: string[] = [];
    for (let index = 0; index < 2; index += 1) {
      cy.createResource()
        .then(response => cy.extractIdFromLocation(response))
        .then(itemId => {
          itemIds.push(String(itemId));
          cy.editResource({ itemId, body: { is_bookable: 1 } });
          cy.intercept('POST', `/api/v2/events/${itemId}`).as(`bookResource${index}`);
        });
    }

    const date = DateTime.local().plus({ months: 1 }).startOf('month').plus({ days: 9 });
    cy.request('PATCH', '/api/v2/users/me', { scheduler_layout: 0 });
    cy.visit(`/scheduler.php?start=${date.toISODate()}T12:00:00`, {
      onBeforeLoad: win => win.localStorage.setItem('persistent_schedulerRange', 'month'),
    });
    cy.get(`#scheduler .fc-daygrid-day[data-date="${date.toISODate()}"] .fc-daygrid-day-frame`).click();

    const comment = 'Book both selected resources';
    cy.get('#itemPickerSelectModal').should('be.visible').within(() => {
      cy.get('#bookSlotPicker .ts-control input').should('be.focused');
      cy.then(() => {
        cy.get(`#bookSlotPicker .ts-dropdown [data-value="${itemIds[0]}"]`).click();
        cy.get('#bookSlotPicker .ts-dropdown').should('be.visible');
        cy.get(`#bookSlotPicker .ts-dropdown [data-value="${itemIds[1]}"]`).click();
      });
      cy.get('#bookSlotChips a').should('have.length', 2);
      cy.get('#bookSlotComment').type(comment);
      cy.get('#bookSlotSubmit').click();
    });

    cy.wait(['@bookResource0', '@bookResource1']).each(interception => {
      expect(interception.request.body.title).to.equal(comment);
      expect(interception.response?.statusCode).to.equal(201);
    });
  });

  it('Configures recurring bookings from the booking form', () => {
    cy.visit('/scheduler.php');
    cy.get('#itemPickerSelectModal')
      .invoke('addClass', 'show')
      .invoke('css', 'display', 'block');
    cy.get('#itemPickerSelectModal').within(() => {
      // the booking details are shown once a resource is selected
      cy.get('#bookSlotDetails').invoke('removeAttr', 'hidden');
      cy.get('#schedulerRecurrenceOptions').should('not.be.visible');
      cy.get('#schedulerRecurrenceEnabled').check({ force: true });
      cy.get('#schedulerRecurrenceOptions').should('be.visible');

      cy.get('#schedulerRecurrenceInterval').clear().type('3');
      cy.get('#schedulerRecurrenceFrequency').select('weekly');
      cy.get('#schedulerRecurrenceWeekly').should('be.visible');
      cy.get('.scheduler-recurrence-weekday[value="2"]').check({ force: true });
      cy.get('.scheduler-recurrence-weekday[value="4"]').check({ force: true });

      cy.get('#schedulerRecurrenceEndMode').select('date');
      cy.get('#schedulerRecurrenceCount').should('not.be.visible');
      cy.get('#schedulerRecurrenceUntil').should('be.visible');
    });
  });

  it('Display Scheduler with selected item', () => {
    // TODO: itemId currently has no real active use
    cy.request('PATCH', '/api/v2/users/me', { scope_items: 2 });
    cy.createBooking().then(itemId => {
      cy.visit(`/scheduler.php?items[]=${itemId}`);
      cy.get('#loading-spinner').should('not.exist');
      cy.get('#scopeBtn').should('not.be.visible');
      cy.get('#scopeItemsLocked').should('be.visible')
        .find('button').should('be.disabled')
        .find('i').should('have.class', 'fa-globe');
      cy.get('[data-cy="selectedItemsDisplay"]').should('contain', 'Cypress booked resource');
    });
  });

  it('Displays the booked resource and booker in the event modal', () => {
    cy.createBooking().then(itemId => {
      // Use the same endpoint as FullCalendar so the test checks the data used by the modal
      cy.request('GET', `/api/v2/events?items[]=${itemId}`).then(response => {
        const event = response.body[0];
        cy.visit(`/scheduler.php?items[]=${itemId}`);
        cy.get('#loading-spinner').should('not.exist');
        cy.contains('.fc-event', event.item_title).click();
        cy.get('#eventModal').should('be.visible');
        cy.get('#eventModalResourceTitle').should('have.text', event.item_title);
        cy.get('#eventModalResourceMeta').should('contain', event.fullname);
        cy.get('#eventResourceSelect').should('have.value', String(itemId));
      });
    });
  });

  it('Creates and cancels a finite recurrence', () => {
    cy.createResource().then(response => {
      cy.extractIdFromLocation(response).then(itemId => {
        cy.editResource({ itemId, body: { is_bookable: 1 } });
        // start at a later time just in case
        const start = DateTime.local()
          .plus({ days: 2 })
          .set({ hour: 10, minute: 0, second: 0, millisecond: 0 });

        cy.request('POST', `/api/v2/events/${itemId}`, {
          title: 'Recurring Cypress booking',
          start: start.toFormat('yyyy-MM-dd HH:mm:ss'),
          end: start.plus({ hours: 1 }).toFormat('yyyy-MM-dd HH:mm:ss'),
          // repeat once a day for three occurrences
          recurrence: {
            frequency: 'daily',
            interval: 1,
            count: 3,
          },
        }).its('status').should('eq', 201);

        cy.request('GET', `/api/v2/events/${itemId}`).then(eventsResponse => {
          expect(eventsResponse.body).to.have.length(3);
          const [first, second, third] = eventsResponse.body;
          expect(first.recurrence_id).to.equal(third.recurrence_id);
          expect(first.recurrence_frequency).to.equal('daily');
          expect(Number(first.recurrence_interval)).to.equal(1);
          expect(first.recurrence_rule).to.deep.equal({
            frequency: 'daily',
            interval: 1,
            count: 3,
          });

          // delete only one
          cy.request('DELETE', `/api/v2/event/${first.id}`)
            .its('status')
            .should('eq', 204);

          // delete all remaining occurrences in one shot
          cy.request('DELETE', `/api/v2/event/${second.id}/recurrences`)
            .its('status')
            .should('eq', 204);
        });

        cy.request('GET', `/api/v2/events/${itemId}`)
          .its('body')
          .should('have.length', 0);
      });
    });
  });
});
