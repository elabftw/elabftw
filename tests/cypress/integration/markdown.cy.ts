describe('Markdown editor', () => {
  let endpoint: string;
  const body = () => cy.get<HTMLTextAreaElement>('[data-cy="markdown-body"]');
  const tool = (command: string) => cy.get(`[data-cy="markdown-${command}"]`);

  beforeEach(() => {
    endpoint = '';
    cy.login();
    cy.request('POST', '/api/v2/experiments', {title: 'Markdown toolbar', content_type: 2})
      .then(response => cy.extractIdFromLocation(response))
      .then(id => {
        endpoint = `/api/v2/experiments/${id}`;
        cy.visit(`/experiments.php?mode=edit&id=${id}`);
      });
    tool('bold').should('be.visible');
    body().clear();
  });

  afterEach(() => {
    if (endpoint) cy.request('DELETE', endpoint);
  });

  it('does not load the rich text editor', () => {
    cy.window().should('not.have.property', 'tinymce');
    cy.get('#editor-skeleton, script[src^="/assets/tinymce"], link[rel="preload"][href^="/assets/tinymce"]').should('not.exist');
  });

  it('toggles formatting on the selection and places the caret inside empty delimiters', () => {
    body().type('one two').then(el => el[0].setSelectionRange(4, 7));
    tool('bold').click();
    body().should('have.value', 'one **two**').and('have.focus');
    tool('bold').click();
    body().should('have.value', 'one two').then(el => el[0].setSelectionRange(7, 7));
    tool('italic').click();
    body().type('three').should('have.value', 'one two_three_');
  });

  it('formats complete lines without consuming the next line', () => {
    body().type('one{enter}two{enter}three').then(el => el[0].setSelectionRange(0, 8));
    tool('ordered').click();
    body().should('have.value', '1. one\n2. two\nthree');
    tool('ordered').click();
    body().should('have.value', 'one\ntwo\nthree');
    tool('code').click();
    body().should('have.value', '```\none\ntwo\n```\nthree');
    tool('code').click();
    tool('quote').click();
    body().should('have.value', '> one\n> two\nthree');
  });

  it('inserts a link and an image and leaves the selection intact on cancellation', () => {
    cy.window().then(win => {
      const prompt = cy.stub(win, 'prompt');
      prompt.onFirstCall().returns(null);
      prompt.onSecondCall().returns('https://example.org/');
      prompt.onThirdCall().returns('https://example.org/image.png');
    });
    body().type('sample{selectall}');
    tool('link').click();
    body().should('have.value', 'sample');
    tool('link').click();
    body().should('have.value', '[sample](https://example.org/)');
    body().clear().type('figure{selectall}');
    tool('image').click();
    body().should('have.value', '![figure](https://example.org/image.png)');
  });

  it('keeps toolbar edits in the native undo history', () => {
    body().type('sample{selectall}');
    tool('bold').click();
    body().should('have.value', '**sample**');
    cy.document().then(doc => doc.execCommand('undo'));
    body().should('have.value', 'sample');
    cy.document().then(doc => doc.execCommand('redo'));
    body().should('have.value', '**sample**');
  });

  it('inserts a step link at the cursor without replacing selected text', () => {
    cy.request('POST', `${endpoint}/steps`, {body: 'Mix'})
      .then(response => cy.extractIdFromLocation(response))
      .then(stepId => {
        cy.reload();
        tool('bold').should('be.visible');
        body().clear().type('before after').then(el => el[0].setSelectionRange(7, 12));
        cy.get(`[data-cy="import-step-body"][data-stepid="${stepId}"]`).click();
        const id = endpoint.split('/').pop();
        body().should('have.value', `before [Mix](?mode=view&id=${id}&highlightstep=${stepId}#step_view_${stepId})after`);
      });
  });

  it('replaces a pasted image placeholder and saves the attachment link', () => {
    cy.intercept('POST', `${endpoint}/uploads`, {
      statusCode: 201, headers: {location: `${endpoint}/uploads/42`},
    });
    cy.intercept('GET', `${endpoint}/uploads/42`, {body: {long_name: 'sample.png', storage: 1}});
    cy.intercept('PATCH', endpoint, {body: {modified_at: '2026-01-01 10:00:00'}}).as('saveImage');
    body().type('sample').then(el => {
      const win = el[0].ownerDocument.defaultView;
      const data = new win.DataTransfer();
      data.items.add(new win.File(['image'], 'sample.png', {type: 'image/png'}));
      // Firefox ignores clipboardData passed to the ClipboardEvent constructor.
      const paste = new win.ClipboardEvent('paste', {bubbles: true, cancelable: true});
      Object.defineProperty(paste, 'clipboardData', {value: data});
      el[0].dispatchEvent(paste);
      expect(paste.defaultPrevented, 'image paste handled').to.equal(true);
    });
    cy.wait('@saveImage').its('request.body.body').should('eq', 'sample\n![image](app/download.php?f=sample.png&storage=1)\n');
  });

  it('sanitizes preview HTML and restores the original source', () => {
    const source = '**sample** <span onclick="alert(1)">text</span>';
    body().type(source);
    tool('preview').click().should('have.attr', 'aria-pressed', 'true');
    tool('bold').should('be.disabled');
    tool('rendered').find('strong').should('have.text', 'sample');
    tool('rendered').find('span').should('not.have.attr', 'onclick');
    tool('preview').click().should('have.attr', 'aria-pressed', 'false');
    tool('bold').should('be.enabled');
    body().should('be.visible').and('have.value', source);
  });

  it('typesets display math and saves Markdown while preview is open', () => {
    const source = '**sample**\n\n$$\nx^2\n$$';
    body().type(source.replaceAll('\n', '{enter}'));
    tool('preview').click();
    tool('rendered').find('mjx-container[display="true"]').should('exist');
    cy.intercept('PATCH', endpoint).as('saveMarkdown');
    cy.get('[data-cy="save-entity-body"]').click();
    cy.wait('@saveMarkdown').its('response.statusCode').should('eq', 200);
    cy.request(endpoint).its('body.body').should('eq', source);
  });
});
