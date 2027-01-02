const emptyScript = {statusCode: 200, headers: {'content-type': 'application/javascript'}, body: ''};

describe('Workspace sidebar', () => {
  beforeEach(() => {
    cy.viewport(1440, 900);
    cy.login();
    cy.visit('/dashboard.php');
    cy.clearLocalStorage();
    cy.reload();
    cy.get('#workspace-sidebar').should('be.visible');
  });

  it('keeps the simplified profile dropdown in the topbar', () => {
    cy.get('html').should('have.class', 'has-workspace-sidebar');
    cy.get('#workspace-sidebar #navbarDropdown').should('not.exist');
    cy.get('#main-navbar #navbarDropdown').should('be.visible').click();
    cy.get('#main-navbar #navbarDropdown').should('have.attr', 'aria-expanded', 'true');
    cy.get('#navbarDropdown + .dropdown-menu').within(() => {
      cy.get('.profile-menu-header').should('be.visible');
      cy.get('a[href="/profile.php"]').should('be.visible');
      cy.get('a[href="/ucp.php?tab=3"]').should('be.visible');
      cy.get('a[href="/dashboard.php"], a[href="/profile.php?tab=3"], a[href="/profile.php?tab=4"]').should('not.exist');
      cy.get('a[href="admin.php"], a[href="sysconfig.php"], [data-target="todolist"]').should('not.exist');
    });
    cy.get('#main-navbar a[href="/profile.php"]').focus().trigger('keydown', { key: 'Escape' });
    cy.get('#navbarDropdown').should('have.focus').and('have.attr', 'aria-expanded', 'false');
    cy.get('#navbarDropdown + .dropdown-menu').should('not.be.visible');
    cy.viewport(390, 844);
    cy.get('#main-navbar #navbarDropdown').should('be.visible').click();
    cy.get('#main-navbar a[href="/profile.php"]').should('be.visible');
    cy.get('#main-navbar a[href="/ucp.php?tab=3"]').click();
    cy.location('pathname').should('eq', '/ucp.php');
    cy.get('[data-tabcontent="3"]').should('be.visible');
  });

  it('opens Team tabs from the sidebar and keeps their selection in sync', () => {
    cy.get('.sidebar-brand').should('have.attr', 'href', 'dashboard.php');
    cy.get('.sidebar-navigation a[href="dashboard.php"]').should('not.exist');
    cy.get('#navTeamDropdown').click().should('have.attr', 'aria-expanded', 'true');
    cy.get('#navTeamDropdown-items a[href="team.php?tab=1"]').should('be.visible');
    cy.get('#navTeamDropdown-items a[href="team.php?tab=3"]').should('be.visible');
    cy.get('#navTeamDropdown-items a[href="team.php?tab=2"]').click();
    cy.location('pathname').should('eq', '/team.php');
    cy.get('#navTeamDropdown-items a[href="team.php?tab=2"]').should('have.attr', 'aria-current', 'page');
    cy.get('[data-tabtarget="3"]').click();
    cy.get('#navTeamDropdown-items a[href="team.php?tab=3"]').should('have.attr', 'aria-current', 'page');
    cy.get('#navTeamDropdown-items a[href="team.php?tab=2"]').should('not.have.attr', 'aria-current');
  });

  it('adapts navigation chrome to all themes and keeps collapse outside the scroll area', () => {
    for (const [theme, sidebar, topbar] of [
      ['', '', 'rgb(246, 249, 252)'],
      ['dark-mode', 'rgb(37, 40, 45)', 'rgb(48, 52, 58)'],
      ['midnight', 'rgb(20, 28, 41)', 'rgb(27, 37, 53)'],
    ]) {
      cy.document().then(doc => {
        doc.documentElement.classList.remove('dark-mode', 'midnight');
        if (theme) doc.documentElement.classList.add(theme);
      });
      if (theme) {
        cy.get('#workspace-sidebar').should('have.css', 'background-color', sidebar);
      } else {
        cy.get('#workspace-sidebar').then($sidebar => {
          const root = $sidebar[0].ownerDocument.documentElement;
          const previous = root.style.getPropertyValue('--primary');
          const priority = root.style.getPropertyPriority('--primary');
          try {
            root.style.setProperty('--primary', '#0c58ab');
            const blue = $sidebar.css('background-color');
            root.style.setProperty('--primary', '#65452c');
            expect($sidebar.css('background-color')).not.to.eq(blue);
          } finally {
            if (previous) root.style.setProperty('--primary', previous, priority);
            else root.style.removeProperty('--primary');
          }
        });
      }
      cy.get('#main-navbar').should('have.css', 'background-color', topbar);
      cy.get('#main-nav').should('have.css', 'background-color', 'rgba(0, 0, 0, 0)');
      if (theme) {
        cy.get('#main-navbar').should('have.css', 'background-image', 'none');
      } else {
        cy.get('#main-navbar').should('have.css', 'background-image').and('include', 'linear-gradient');
      }
      cy.get('.sidebar-footer .sidebar-collapse').should('be.visible');
      cy.get('.sidebar-scroll .sidebar-collapse').should('not.exist');
    }
  });

  it('collapses and expands using the keyboard and remembers the width', () => {
    cy.get('.sidebar-resize').focus().trigger('keydown', { key: 'Home' });
    cy.get('html').should('have.class', 'workspace-sidebar-compact');
    cy.get('.sidebar-resize').should('have.attr', 'aria-valuenow', '64');
    cy.reload();
    cy.get('html').should('have.class', 'workspace-sidebar-compact');
    cy.get('.sidebar-collapse').click();
    cy.get('html').should('not.have.class', 'workspace-sidebar-compact');
    cy.get('#navExperimentsDropdown').click();
    cy.get('#navExperimentsDropdown').should('have.attr', 'aria-expanded', 'true');
    cy.get('#navExperimentsDropdown-items a[href="experiments.php?scope=1"]').should('be.visible');
  });

  it('browses categories and statuses from the sidebar', () => {
    for (const type of ['experiments', 'resources']) {
      const group = type === 'experiments' ? '#navExperimentsDropdown' : '#navResourcesDropdown';
      cy.get(group).click();
      for (const kind of ['categories', 'status']) {
        const panel = `#nav-${type}-${kind}-browse`;
        cy.get(`[aria-controls="${panel.slice(1)}"]`).click().should('have.attr', 'aria-expanded', 'true');
        cy.get(panel).scrollIntoView().should('be.visible');
        cy.get(`${panel} input`).type('__no_matching_sidebar_filter__');
        cy.get(`${panel} a:visible`).should('not.exist');
        cy.get(`${panel} input`).clear();
        cy.get(`${panel} a`).first().scrollIntoView().should('be.visible');
        cy.get(`[aria-controls="${panel.slice(1)}"]`).click().should('have.attr', 'aria-expanded', 'false');
      }
      if (type === 'experiments') cy.get(group).click();
    }
    cy.get('[aria-controls="nav-resources-status-browse"]').click();
    cy.get('#nav-resources-status-browse a').first().then($link => {
      const href = $link.attr('href') ?? '';
      cy.wrap($link).click();
      cy.location('pathname').should('eq', '/database.php');
      cy.location('search').should('include', href.split('?')[1]);
    });
  });

  it('opens compact flyouts without resizing the sidebar', () => {
    cy.get('.sidebar-collapse').click();
    cy.get('#navResourcesDropdown').trigger('pointerenter', { eventConstructor: 'PointerEvent', pointerType: 'mouse' });
    cy.get('#navResourcesDropdown-items').should('be.visible').and('have.class', 'sidebar-flyout');
    cy.get('html').should('have.class', 'workspace-sidebar-compact');
    cy.get('.sidebar-resize').should('have.attr', 'aria-valuenow', '64');
    cy.get('#navResourcesDropdown-items a[href="database.php?scope=1"]').should('be.visible');
    cy.get('#navExperimentsDropdown').trigger('pointerenter', { eventConstructor: 'PointerEvent', pointerType: 'mouse' });
    cy.get('#navResourcesDropdown-items').should('not.be.visible');
    cy.get('#navExperimentsDropdown-items').should('be.visible');
    cy.get('#navExperimentsDropdown').focus().trigger('keydown', { key: 'Escape' });
    cy.get('#navExperimentsDropdown-items').should('not.be.visible');
    cy.get('#navExperimentsDropdown').should('be.focused').and('have.attr', 'aria-expanded', 'false');
    cy.get('#navResourcesDropdown').focus().trigger('keydown', { key: 'ArrowRight' });
    cy.get('#navResourcesDropdown-items').should('be.visible');
    cy.get('#navResourcesDropdown-items').find(':focus').should('exist');
    cy.get('#navResourcesDropdown-items a[href="database.php?scope=1"]').click();
    cy.location('pathname').should('eq', '/database.php');
    cy.get('html').should('have.class', 'workspace-sidebar-compact');
  });

  it('opens the listing with one click on a compact entity icon', () => {
    cy.intercept({method: 'GET', pathname: '/api/v2/items'}).as('resourcesListing');
    cy.intercept({method: 'GET', pathname: '/api/v2/experiments'}).as('experimentsListing');
    cy.get('.sidebar-collapse').click();
    cy.get('#navResourcesDropdown').click();
    cy.location('pathname').should('eq', '/database.php');
    cy.location('search').should('eq', '');
    cy.get('html').should('have.class', 'workspace-sidebar-compact');
    cy.wait('@resourcesListing').its('response.statusCode').should('eq', 200);
    cy.get('#navExperimentsDropdown').click();
    cy.location('pathname').should('eq', '/experiments.php');
    cy.location('search').should('eq', '');
    cy.wait('@experimentsListing').its('response.statusCode').should('eq', 200);
  });

  it('pins a navigation link and remembers it across pages', () => {
    // Headless browsers can report no hover capability even at desktop widths.
    cy.get('.sidebar-pin-edit').then($edit => {
      if ($edit.is(':visible')) cy.wrap($edit).click();
    });
    const link = '.sidebar-navigation a[href="scheduler.php"]';
    cy.get(link).focus();
    cy.press(Cypress.Keyboard.Keys.TAB);
    cy.get(`${link} + .sidebar-pin`).should('be.focused').and('be.visible').click();
    cy.get('#sidebar-pinned-items a[href="scheduler.php"]').should('be.visible');
    cy.reload();
    cy.get('#sidebar-pinned-items a[href="scheduler.php"]').should('be.visible').click();
    cy.location('pathname').should('eq', '/scheduler.php');
    // only the source link announces the current page, the pinned copy stays visually active
    cy.get('#sidebar-pinned-items a[href="scheduler.php"]').should('have.class', 'active').and('not.have.attr', 'aria-current');
    cy.get('#workspace-sidebar [aria-current="page"]').should('have.length', 1);
    cy.get('#sidebar-pinned-items a[href="scheduler.php"]').parent().find('.sidebar-pin').click();
    cy.get('#sidebar-pinned-items a[href="scheduler.php"]').should('not.exist');
  });

  it('reorders only pinned links and remembers their order', () => {
    cy.get('.sidebar-pin-edit').then($edit => {
      if ($edit.is(':visible')) cy.wrap($edit).click();
    });
    cy.get('.sidebar-navigation a[href="scheduler.php"] + .sidebar-pin').click({force: true});
    cy.get('#navExperimentsDropdown').click();
    cy.get('#navExperimentsDropdown-items a[href="experiments.php?scope=1"] + .sidebar-pin').click({force: true});
    const menu = '#sidebar-pinned-items';
    cy.get('.sidebar-navigation .sidebar-pin-grip').should('not.exist');
    cy.get(`${menu} .sidebar-link + .sidebar-pin-grip + .sidebar-pin`).should('have.length', 2);
    cy.get(menu).should('have.class', 'ui-sortable');
    cy.get(`${menu} .sidebar-pin-grip`).last().focus().trigger('keydown', {key: 'ArrowUp'});
    cy.get(`${menu} a`).first().should('have.attr', 'href', 'experiments.php?scope=1');
    cy.reload();
    cy.get(`${menu} a`).first().should('have.attr', 'href', 'experiments.php?scope=1');
    cy.get(menu).should('have.class', 'ui-sortable').then($menu => {
      const list = $menu[0];
      const doc = list.ownerDocument;
      const win = doc.defaultView as Window & typeof globalThis;
      const grip = list.querySelector<HTMLButtonElement>('.sortableHandle');
      list.scrollIntoView({block: 'nearest'});
      grip.focus({preventScroll: true});
      const handle = grip.getBoundingClientRect();
      const target = list.lastElementChild.getBoundingClientRect();
      const x = handle.left + handle.width / 2;
      const startY = handle.top + handle.height / 2;
      const endY = target.bottom - 1;
      const mouse = (type: string, y: number, element: EventTarget = doc) => element.dispatchEvent(new win.MouseEvent(type, {
        view: win, bubbles: true, cancelable: true, button: 0, buttons: type === 'mouseup' ? 0 : 1, clientX: x, clientY: y,
      }));
      mouse('mousedown', startY, grip);
      mouse('mousemove', startY + 6);
      expect(list.querySelector('.ui-sortable-helper'), 'mouse drag started').not.to.eq(null);
      for (let y = startY + 12; y < endY; y += 6) mouse('mousemove', y);
      mouse('mousemove', endY);
      mouse('mouseup', endY);
    });
    cy.get(`${menu} a`).first().should('have.attr', 'href', 'scheduler.php');
    cy.reload();
    cy.get(`${menu} a`).first().should('have.attr', 'href', 'scheduler.php');
  });

  it('shows unpinned buttons on mobile only while managing pins', () => {
    cy.viewport(390, 844);
    cy.get('#main-navbar .navbar-toggler').click();
    const pin = '.sidebar-navigation a[href="scheduler.php"] + .sidebar-pin';
    cy.get(pin).should('not.be.visible');
    cy.get('.sidebar-pin-edit').click().should('have.attr', 'aria-pressed', 'true');
    cy.get(pin).should('be.visible').click();
    cy.get('#sidebar-pinned-items a[href="scheduler.php"]').should('be.visible');
    cy.get('.sidebar-pin-edit').click().should('have.attr', 'aria-pressed', 'false');
    cy.get(pin).should('be.visible').click();
    cy.get(pin).should('not.be.visible');
  });

  it('renders complete navigation in the HTTP response before scripts run', () => {
    cy.request('/dashboard.php').its('body').then(body => {
      const doc = new DOMParser().parseFromString(body, 'text/html');
      expect(doc.documentElement.classList.contains('has-workspace-sidebar')).to.eq(true);
      expect(doc.querySelector('#workspace-sidebar .sidebar-navigation a[href="scheduler.php"]')).not.to.eq(null);
      expect(doc.querySelector('#workspace-sidebar #navResourcesDropdown-items a[href="database.php?scope=1"]')).not.to.eq(null);
      expect(doc.querySelector('#workspace-sidebar #todolistPanel')).not.to.eq(null);
      expect(doc.querySelector('#main-nav > .navbar-nav')).to.eq(null);
    });
    cy.get('#main-nav > .navbar-nav').should('not.exist');
  });

  it('shows navigation even without either JavaScript bundle', () => {
    cy.intercept('GET', '**/assets/sidebar-bootstrap.bundle.js*', emptyScript);
    cy.intercept('GET', '**/assets/main.bundle.js*', emptyScript);
    cy.visit('/experiments.php?scope=1');
    cy.reload(true);
    cy.get('#workspace-sidebar').should('be.visible').and('not.have.attr', 'data-initialized');
    cy.get('#navExperimentsDropdown-items a[href="experiments.php?scope=1"]').should('be.visible').and('have.attr', 'aria-current', 'page');
    cy.get('.sidebar-navigation a[href="scheduler.php"]').should('be.visible');
  });

  it('renders the sidebar independently of the deferred main bundle', () => {
    cy.intercept('GET', '**/assets/main.bundle.js*', emptyScript).as('mainBundle');
    cy.reload(true);
    cy.wait('@mainBundle');
    cy.get('#workspace-sidebar').should('be.visible');
    cy.get('#navExperimentsDropdown').click().should('have.attr', 'aria-expanded', 'true');
    cy.get('#navExperimentsDropdown-items a[href="experiments.php?scope=1"]').should('be.visible');
  });

  it('keeps expanded navigation groups when following links', () => {
    cy.get('#navExperimentsDropdown').click().should('have.attr', 'aria-expanded', 'true');
    cy.get('#navResourcesDropdown').click().should('have.attr', 'aria-expanded', 'true');
    cy.get('.sidebar-navigation a[href="scheduler.php"]').click();
    cy.location('pathname').should('eq', '/scheduler.php');
    cy.get('#navExperimentsDropdown').should('have.attr', 'aria-expanded', 'true');
    cy.get('#navResourcesDropdown').should('have.attr', 'aria-expanded', 'true');
    cy.get('.sidebar-navigation a[href="scheduler.php"]').should('have.attr', 'aria-current', 'page');
  });

  it('opens the steps flyout and filters unfinished steps on any page', () => {
    cy.intercept('GET', '**/api/v2/unfinished_steps?scope=user', {
      experiments: [{id: 1, title: 'PCR experiment', steps: [['1', 'Prepare samples']]}],
      items: [{id: 1, title: 'Microscope', steps: [['1', 'Clean lens']]}],
    }).as('mySteps');
    cy.intercept('GET', '**/api/v2/unfinished_steps?scope=team', {
      experiments: [{id: 2, title: 'Team experiment', steps: [['2', 'Check results'], ['3', 'Review results']]}],
      items: [],
    }).as('teamSteps');
    cy.visit('/team.php');
    cy.get('.sidebar-collapse').click();
    cy.get('#stepsPanelOpener').scrollIntoView().trigger('pointerenter', {eventConstructor: 'PointerEvent', pointerType: 'mouse'});
    cy.wait('@mySteps');
    cy.get('#stepsPanel').should('be.visible').and('have.class', 'sidebar-flyout');
    cy.get('#todoStepsExperiments').should('be.visible').and('contain', 'Prepare samples');
    cy.get('#todoStepsItemsTab').parent().click();
    cy.get('#todoStepsItems').should('be.visible').and('contain', 'Clean lens');
    cy.get('#todoStepsExperiments').should('not.be.visible');
    cy.get('input[name="todoStepsScope"][value="team"]').check();
    cy.wait('@teamSteps');
    cy.get('#todoStepsExperimentsTab').parent().click();
    cy.get('#todoStepsExperiments').should('be.visible').and('contain', 'Check results');
    cy.get('html').should('have.class', 'workspace-sidebar-compact');
    cy.intercept('PATCH', '**/api/v2/experiments/2/steps/2', {statusCode: 200, body: {}}).as('finishStep');
    cy.get('#todo_step_experiments_2').check();
    cy.wait('@finishStep');
    cy.get('#todo_step_experiments_2').should('not.exist');
    cy.get('#todoStepsExperiments').should('contain', 'Review results');
    cy.get('@teamSteps.all').should('have.length', 1);
    cy.get('#stepsPanelOpener').focus().trigger('keydown', {key: 'Escape'});
    cy.get('#stepsPanel').should('not.be.visible');
  });

  it('opens the todolist beside the expanded sidebar and completes a task', () => {
    cy.intercept('GET', '**/api/v2/todolist', [{id: 123, body: 'Prepare samples'}]).as('tasks');
    cy.intercept('DELETE', '**/api/v2/todolist/123', {statusCode: 204}).as('done');
    cy.get('#todolistPanelOpener').scrollIntoView().trigger('pointerenter', {eventConstructor: 'PointerEvent', pointerType: 'mouse'});
    cy.get('#workspace-sidebar #todolistPanel').should('be.visible').and('have.css', 'position', 'fixed');
    cy.get('#todolistPanel #todolist').should('be.visible');
    cy.get('#stepsPanel').should('not.be.visible');
    cy.wait('@tasks');
    cy.get('#todoItem_123 input[type="checkbox"]').should('not.be.checked').check();
    cy.wait('@done');
    cy.get('#todoItem_123').should('not.exist');
    cy.get('#todolistPanelOpener').focus().trigger('keydown', {key: 'Escape'});
    cy.get('#todolistPanel').should('not.be.visible');
  });

  it('loads favorite tags from any page and reveals utility panels with shortcuts', () => {
    cy.intercept('GET', '**/api/v2/favtags*', [{tags_id: 1, tag: 'PCR'}, {tags_id: 2, tag: 'Microscopy'}]).as('favoriteTags');
    cy.visit('/team.php');
    cy.get('#favtagsPanelOpener').scrollIntoView().trigger('pointerenter', {eventConstructor: 'PointerEvent', pointerType: 'mouse'});
    cy.wait('@favoriteTags');
    cy.get('#workspace-sidebar #favtagsPanel').should('be.visible').and('have.css', 'position', 'fixed');
    cy.get('#favtagsTagsDiv').should('contain', 'PCR').and('contain', 'Microscopy');
    cy.get('#filterFavTags').type('PCR');
    cy.contains('#favtagsTagsDiv li', 'Microscopy').should('not.be.visible');
    cy.get('#filterFavTags').clear();
    cy.get('#todolistPanel').should('not.be.visible');
    cy.get('.sidebar-collapse').click();
    cy.get('#favtagsPanel').should('not.be.visible');
    cy.get('#favtagsPanelOpener').click();
    cy.get('#favtagsPanel').should('be.visible');
    cy.get('.sidebar-collapse').click();
    cy.get('#favtagsPanelOpener').focus();
    cy.get('body').type('f');
    cy.get('#favtagsPanel').should('be.visible');
    cy.get('#favtagsPanelOpener').focus();
    cy.get('body').type('f');
    cy.get('#favtagsPanel').should('be.visible');
    cy.get('#favtagsPanelOpener').focus();
    cy.get('body').type('t');
    cy.get('#todolistPanel').should('be.visible');
    cy.viewport(390, 844);
    cy.get('#workspace-drawer #workspace-sidebar').should('exist');
    cy.get('#workspace-drawer').should('not.have.attr', 'open');
    cy.get('#todolistPanel').should('have.attr', 'hidden');
    cy.get('#main-navbar .navbar-toggler').should('be.visible').focus();
    cy.get('body').type('t');
    cy.get('#workspace-drawer[open] #todolistPanelOpener').should('have.attr', 'aria-expanded', 'true');
    cy.get('#workspace-drawer[open] #todolistPanel input.form-control').scrollIntoView();
    cy.get('#workspace-drawer[open] #todolistPanel input.form-control').should('be.visible');
  });

  it('keeps the drawer open while interacting with utility panels on mobile', () => {
    cy.viewport(390, 844);
    cy.get('#main-navbar .navbar-toggler').click();
    cy.get('#todolistPanelOpener').click();
    cy.get('#workspace-drawer').should('have.attr', 'open');
    cy.get('#todolistPanel #todolist input.form-control').should('be.visible').type('A new draft task');
    cy.get('#workspace-drawer').should('have.attr', 'open');
    cy.get('#stepsPanelOpener').click();
    cy.get('#stepsPanelOpener').should('have.attr', 'aria-expanded', 'true');
    cy.get('#stepsPanel h3').scrollIntoView();
    cy.get('#stepsPanel h3').should('be.visible');
    cy.get('#workspace-drawer').should('have.attr', 'open');
    cy.get('#favtagsPanelOpener').click();
    cy.get('#createFavTagInput').scrollIntoView();
    cy.get('#createFavTagInput').should('be.visible').type('test');
    cy.get('#workspace-drawer').should('have.attr', 'open');
  });

  it('fits the navigation in a narrow mobile viewport', () => {
    cy.viewport(320, 568);
    cy.get('#main-navbar').should('be.visible').then($nav => {
      expect($nav[0].getBoundingClientRect().right).to.be.at.most(321);
    });
    cy.get('#main-navbar .navbar-toggler').click();
    cy.get('#workspace-drawer[open]').should($drawer => {
      expect($drawer[0].getBoundingClientRect().width).to.be.at.most(320);
    });
    cy.get('#workspace-sidebar .sidebar-link').first().should('have.css', 'font-size', '16px');
    cy.get('#todolistPanelOpener').click();
    cy.get('#todolist input.form-control').should('have.css', 'font-size', '16px');
  });

  it('opens Create directly and preselects the type of the current page', () => {
    for (const [page, type] of [
      ['/dashboard.php', 'experiments'],
      ['/experiments.php', 'experiments'],
      ['/database.php', 'items'],
      ['/templates.php', 'experiments_templates'],
      ['/resources-templates.php', 'items_types'],
    ]) {
      cy.visit(page);
      cy.get('h1#pageTitle').should('have.class', 'visually-hidden');
      if (page !== '/dashboard.php') {
        cy.get('[data-action="toggle-create-modal"]').should('have.length', 1);
      }
      cy.get('#sidebar-create-button').should('not.have.attr', 'aria-expanded');
      cy.get('#sidebar-create-button').click();
      cy.get('#createModal').should('be.visible');
      cy.get('#createModal input[name="type"]').should('have.length', 4).and('be.visible');
      cy.get(`#createModal input[name="type"][value="${type}"]`).should('be.checked');
      cy.get('#createNewSubmitBtn').should('have.attr', 'data-type', type);
      const disabled = ['experiments_templates', 'items_types'].includes(type);
      cy.get('#createTplToggleBtn').should('be.visible').and(disabled ? 'be.disabled' : 'not.be.disabled');
      cy.get('#createModal .modal-body hr').should('be.visible');
      cy.get('#createNewFormTitle').should('be.focused');
      cy.get('#createModal [data-bs-dismiss="modal"]').last().click();
      cy.get('#createModal').should('not.be.visible');
    }
  });

  it('keeps the template chooser visible when changing type', () => {
    cy.get('#sidebar-create-button').click();
    cy.get('#createNewTypeExperimentsTemplates').check();
    cy.get('#createTplToggleBtn').should('be.visible').and('be.disabled');
    cy.get('#createNewTypeItems').check();
    cy.get('#createTplToggleBtn').should('be.visible').and('not.be.disabled');
  });

  it('returns from an entry to its filtered listing using the breadcrumb', () => {
    const title = `breadcrumb${Date.now()}`;
    cy.createEntity('item', title);
    cy.visit('/database.php?scope=1');
    cy.get('#extendedArea').should('be.visible').type(title);
    cy.location('search').should(search => {
      expect(new URLSearchParams(search).get('q')).to.eq(title);
    });
    cy.get('.sidebar-page-title [data-filtered-results]').should('be.visible');
    cy.contains('a[href*="mode=view"]', title).click();
    cy.get('.sidebar-page-title [aria-current="page"]').should('contain', title);
    cy.get('.sidebar-page-title [data-filtered-results] a').invoke('attr', 'href').then(href => {
      cy.get('#topToolbar [data-back-to-listing]').should('have.attr', 'href', href);
    });
    cy.get('.sidebar-page-title [data-filtered-results] a').click();
    cy.location('search').should(search => {
      const params = new URLSearchParams(search);
      expect(params.get('scope')).to.eq('1');
      expect(params.get('q')).to.eq(title);
    });
  });

  it('opens a modal mobile drawer and restores focus on close', () => {
    cy.viewport(390, 844);
    cy.get('#workspace-drawer').should('not.have.attr', 'open');
    cy.get('#main-navbar .navbar-toggler').click();
    cy.get('#workspace-drawer').should('have.attr', 'open');
    // Only the drawer should respond to the hamburger, never Bootstrap's collapse.
    cy.get('#main-nav').should('not.have.class', 'collapsing').and('not.have.class', 'show');
    cy.get('.sidebar-close').should('be.focused').click();
    cy.get('#workspace-drawer').should('not.have.attr', 'open');
    cy.get('#main-navbar .navbar-toggler').should('be.focused');
    cy.get('#main-navbar .navbar-toggler').click();
    cy.get('#sidebar-create-button').click();
    cy.get('#workspace-drawer').should('not.have.attr', 'open');
    cy.get('#createModal').should('be.visible');
  });
});
