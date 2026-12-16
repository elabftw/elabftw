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

      cy.get('#itemPickerSelectModal').should('be.visible').within(() => {
        cy.get('#bookSlotChips a').should('have.length', 1)
          .and('have.attr', 'href', `database.php?mode=view&id=${preselectedId}`);
        cy.get('#bookSlotPicker .ts-control input').click();
        cy.get(`#bookSlotPicker .ts-dropdown [data-value="${secondId}"]`).click();
        cy.get('#bookSlotPicker .ts-dropdown').should('be.visible');
        cy.get(`#bookSlotPicker .ts-dropdown [data-value="${thirdId}"]`).click();
        cy.get('#bookSlotChips a').should('have.length', 3);
        cy.get('#bookSlotComment').focus().type(comment);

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

      cy.get('#itemPickerSelectModal').should('not.be.visible');

      for (const itemId of itemIds) {
        // Use the calendar feed, which includes the booker's fullname for the event modal.
        const eventsUrl = `/api/v2/events?items[]=${itemId}`;
        cy.request('GET', eventsUrl).then(({ body: events }) => {
          expect(events).to.have.length(recurrence.count);
          expect(events.map(event => event.start.slice(0, 10))).to.have.members(expectedDates);
          const [first, second] = events;
          expect(first.recurrence_id).to.be.a('string').and.not.equal('');
          for (const event of events) {
            expect(event.title_only).to.equal(comment);
            expect(event.recurrence_id).to.equal(first.recurrence_id);
            expect(event.recurrence_frequency).to.equal(recurrence.frequency);
            expect(Number(event.recurrence_interval)).to.equal(recurrence.interval);
            expect(event.recurrence_rule).to.deep.equal(recurrence);
          }

          if (itemId === preselectedId) {
            cy.contains('.fc-event', comment).click();
            cy.get('#eventModal').should('be.visible');
            cy.get('#eventModalResourceTitle').should('have.text', first.item_title);
            cy.get('#eventModalResourceMeta').should('contain', first.fullname);
            cy.get('#eventResourceSelect').should('have.value', String(itemId));
          }

          cy.request('DELETE', `/api/v2/event/${first.id}`).its('status').should('eq', 204);
          cy.request('GET', eventsUrl).its('body').should('have.length', 2);
          cy.request('DELETE', `/api/v2/event/${second.id}/recurrences`).its('status').should('eq', 204);
          cy.request('GET', eventsUrl).its('body').should('be.empty');
        });
      }
    });
  });
});
