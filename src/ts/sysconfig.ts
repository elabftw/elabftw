/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import { clearForm, collectForm, reloadElements, toggleIcon } from './misc';
import { Action, Model } from './interfaces';
import type { BinaryValue } from './interfaces';
import i18next from './i18n';
import tinymce from 'tinymce/tinymce';
import { getEditor } from './Editor.class';
import { notify } from './notify';
import { ApiC } from './api';
import { hideModal, showModal, showModalAndFocusFirstInput } from './modal';
import { SemverCompare } from './SemverCompare.class';
import { on } from './handlers';
import TomSelect from 'tom-select/base';


function updateTsFieldsVisibility(select: HTMLSelectElement) {
  const noAccountTsa = ['dfn', 'digicert', 'sectigo', 'globalsign'];
  const accountTsa = ['universign', 'dgn', 'evidency', 'deltablot', 'scimatic'];
  // SciMatic Proof only needs an API key (the password field) and has its own help text
  const isSciMatic = select.value === 'scimatic';
  document.getElementById('ts_logindiv').toggleAttribute('hidden', isSciMatic);
  document.getElementById('ts_scimaticdiv').toggleAttribute('hidden', !isSciMatic);
  if (noAccountTsa.includes(select.value)) {
    // mask all
    document.getElementById('ts_loginpass').toggleAttribute('hidden', true);
    document.getElementById('ts_urldiv').toggleAttribute('hidden', true);
  } else if (accountTsa.includes(select.value)) {
    // only make loginpass visible
    document.getElementById('ts_loginpass').removeAttribute('hidden');
    document.getElementById('ts_urldiv').toggleAttribute('hidden', true);
  } else if (select.value === 'custom') {
    // show all
    document.getElementById('ts_loginpass').removeAttribute('hidden');
    document.getElementById('ts_urldiv').removeAttribute('hidden');
  }
}

interface Cert {
  id: number;
  idp: number;
  purpose: BinaryValue;
  purpose_human: string;
  x509: string;
  sha256: string;
  not_before: string;
  not_after: string;
  is_active: BinaryValue;
  created_at: string;
  modified_at: string;
}

interface Endpoint {
  id: number;
  idp: number;
  binding: BinaryValue;
  binding_urn: string;
  is_slo: BinaryValue;
  service_type: string;
  location: string;
  created_at: string;
  modified_at: string;
}

const endpointCols: (keyof Endpoint)[] = [
  'id',
  'binding_urn',
  'location',
  'service_type',
  'created_at',
  'modified_at',
];

const cols: (keyof Cert)[] = [
  'id',
  'purpose_human',
  'not_before',
  'not_after',
  'created_at',
  'modified_at',
  'sha256',
  'x509',
];

const shorten = (s: string, n = 16) =>
  s.length <= 2 * n ? s : s.slice(0, n) + '...' + s.slice(-n);

function renderCerts(certs: Cert[]): void {
  const tbody = document.getElementById('idpCertsTableBody') as HTMLTableSectionElement;
  const template = document.getElementById('certRow') as HTMLTemplateElement;

  tbody.replaceChildren(
    ...certs.map(cert => {
      const row = template.content.firstElementChild!.cloneNode(true) as HTMLTableRowElement;
      const cells = Array.from(row.children) as HTMLTableCellElement[];

      cols.forEach((key, i) => {
        let value: unknown = cert[key];
        if (key === 'sha256' || key === 'x509') value = shorten(String(value));
        cells[i].textContent = String(value);
      });

      return row;
    }),
  );
  // now the delete cert select element
  const select = document.getElementById('idpCertDeleteSelect');
  select.innerHTML = '';
  certs.forEach(cert => {
    const option = document.createElement('option');
    option.value = String(cert.id);
    option.textContent = `${cert.id} - ${cert.purpose_human} - ${cert.not_after} - ${cert.sha256}`;
    select.appendChild(option);
  });
}

function renderEndpoints(endpoints: Endpoint[]): void {
  const tbody = document.getElementById('idpEndpointsTableBody') as HTMLTableSectionElement;
  const template = document.getElementById('endpointRow') as HTMLTemplateElement;

  tbody.replaceChildren(
    ...endpoints.map(endpoint => {
      const row = template.content.firstElementChild!.cloneNode(true) as HTMLTableRowElement;
      const cells = Array.from(row.children) as HTMLTableCellElement[];

      endpointCols.forEach((key, i) => {
        cells[i].textContent = String(endpoint[key]);
      });

      return row;
    }),
  );
  // now the delete endpoint select element
  const select = document.getElementById('idpEndpointDeleteSelect');
  select.innerHTML = '';
  endpoints.forEach(endpoint => {
    const option = document.createElement('option');
    option.value = String(endpoint.id);
    option.textContent = `${endpoint.id} - ${endpoint.binding_urn} - ${endpoint.service_type} - ${endpoint.location}`;
    select.appendChild(option);
  });
}

// GET the latest version information
function checkForUpdate() {
  const updateUrl = 'https://get.elabftw.net/updates.json';
  const currentVersionDiv = document.getElementById('currentVersion');
  if (!currentVersionDiv) return;
  const latestVersionDiv = document.getElementById('latestVersion');
  const currentVersion = currentVersionDiv.innerText;
  // Note: this doesn't work on Chrome
  // see: https://bugs.chromium.org/p/chromium/issues/detail?id=571722
  // normal user-agent will be sent
  const headers = new Headers({
    'User-Agent': 'Elabftw/' + currentVersion,
  });

  fetch(updateUrl, {
    headers: headers,
  }).then(response => {
    if (!response.ok) {
      throw new Error('Error fetching latest version!');
    }
    return response.json();
  }).then(data => {
    latestVersionDiv.append(data.version);
    const SemverCompareC = new SemverCompare(currentVersion, data.version);
    if (SemverCompareC.isOld()) {
      currentVersionDiv.style.color = 'red';
      const warningDiv = document.createElement('div');
      warningDiv.classList.add('alert', 'alert-warning');
      const chevron = document.createElement('i');
      chevron.classList.add('fas', 'fa-chevron-right', 'color-warning', 'fa-fw');
      warningDiv.appendChild(chevron);
      const text = document.createElement('span');
      text.classList.add('ms-1');
      text.innerText = `${data.date} - ${i18next.t('new-version')}`;
      warningDiv.appendChild(text);
      const updateButton = document.createElement('button');
      updateButton.type = 'button';
      updateButton.classList.add('btn', 'btn-primary', 'ms-2', 'external-link');
      updateButton.innerText = i18next.t('view-upgrade-guide');
      updateButton.addEventListener('click', () => window.open('https://doc.elabftw.net/docs/install/upgrade/update', '_blank'));
      const changelogButton = document.createElement('button');
      changelogButton.type = 'button';
      changelogButton.classList.add('btn', 'btn-primary', 'ms-2', 'external-link');
      changelogButton.innerText = i18next.t('read-release-notes');
      changelogButton.addEventListener('click', () => window.open('https://github.com/elabftw/elabftw/releases', '_blank'));

      warningDiv.appendChild(updateButton);
      warningDiv.appendChild(changelogButton);
      document.getElementById('versionNotifZone').appendChild(warningDiv);
    } else {
      // show a little green check if we have latest version
      const successIcon = document.createElement('i');
      successIcon.style.color = 'green';
      successIcon.classList.add('fas', 'fa-check', 'fa-lg', 'ms-1');
      latestVersionDiv.appendChild(successIcon);
    }
  }).catch(error => latestVersionDiv.append(error));
}

const updateBrandingPreview = (brandingId: string, file: Blob): void => {
  const img = document.querySelector<HTMLImageElement>(`img[data-branding-preview="${brandingId}"]`);

  if (!img) {
    reloadElements(['brandingLogos']);
    return;
  }

  const previousObjectUrl = img.dataset.objectUrl;
  if (previousObjectUrl) {
    URL.revokeObjectURL(previousObjectUrl);
  }

  const objectUrl = URL.createObjectURL(file);
  img.dataset.objectUrl = objectUrl;
  img.src = objectUrl;
};

const uploadBranding = async (brandingId: string, file: Blob, filename: string): Promise<void> => {
  const formData = new FormData();
  formData.append('action', 'update');
  formData.append('file', file, filename);

  await ApiC.post(`instance/branding/${brandingId}`, formData);

  updateBrandingPreview(brandingId, file);
};

const defaultBrandingAssets: Record<string, string> = {
  '1': '/assets/images/logo-header.svg',
  '2': '/assets/images/logo-light.svg',
  '3': '/assets/images/logo-dark.svg',
  '4': '/assets/images/favicon.svg',
};

if (window.location.pathname === '/sysconfig.php') {

  checkForUpdate();

  new TomSelect('#allowed_unauthenticated_languages', { plugins: ['remove_button'] });

  on('save-unauthenticated-languages', () => {
    const select = document.getElementById('allowed_unauthenticated_languages') as HTMLSelectElement;
    const languages = Array.from(select.selectedOptions, option => option.value).join(',');
    ApiC.patch(Model.Config, { allowed_unauthenticated_languages: languages });
  });

  document.addEventListener('change', async event => {
    const input = event.target;

    if (!(input instanceof HTMLInputElement) || input.dataset.action !== 'upload-branding') {
      return;
    }

    const brandingId = input.dataset.target;
    const file = input.files?.[0];

    if (!brandingId || !file) {
      return;
    }

    try {
      await uploadBranding(brandingId, file, file.name);
    } finally {
      input.value = '';
    }
  });

  on('reset-branding', async (el: HTMLElement) => {
    const brandingId = el.dataset.target;

    if (!brandingId) {
      return;
    }

    const url = defaultBrandingAssets[brandingId];

    if (!url) {
      return;
    }

    const res = await fetch(url, { cache: 'no-cache' });
    if (!res.ok) {
      throw new Error(`Could not load default branding asset: ${url}`);
    }
    const blob = await res.blob();
    const filename = url.split('/').pop() ?? 'branding.svg';

    await uploadBranding(brandingId, blob, filename);
  });

  // TEST EMAIL
  on('send-test-email', async (el: HTMLElement, event: Event) => {
    event.preventDefault();
    const form = document.getElementById('testEmailForm') as HTMLFormElement;
    const params = collectForm(form);
    const button = el as HTMLButtonElement;
    button.disabled = true;
    const buttonText = button.innerText;
    button.innerText = i18next.t('please-wait');
    ApiC.post('instance', params).then(() => {
      button.innerText = buttonText;
    }).catch(() => {
      button.innerText = i18next.t('error');
      // TODO don't hardcode colors
      button.style.backgroundColor = '#e6614c';
    }).finally(() => button.disabled = false);
  });

  // MASS MAIL
  on('send-mass-email', async (el: HTMLElement, event: Event) => {
    event.preventDefault();
    const form = document.getElementById('massEmailForm') as HTMLFormElement;
    const params = collectForm(form);
    // body is in the tinymce editor, not in the textarea
    params['body'] = tinymce.get('massBody').getContent();
    const button = (el as HTMLButtonElement);
    button.disabled = true;
    const buttonText = button.innerText;
    button.innerText = i18next.t('please-wait');
    ApiC.post('instance', params).then(() => {
      button.innerText = buttonText;
      form.reset();
      tinymce.get('massBody').setContent('');
    }).catch(() => {
      button.innerText = i18next.t('error');
      // TODO don't hardcode colors
      button.style.backgroundColor = '#e6614c';
    }).finally(() => button.disabled = false);
  });

  // Timestamp provider select
  if (document.getElementById('ts_authority')) {
    const select = (document.getElementById('ts_authority') as HTMLSelectElement);
    // trigger the function when the value is changed
    select.addEventListener('change', () => {
      updateTsFieldsVisibility(select);
    });
    // and also on page load
    updateTsFieldsVisibility(select);
  }

  on('post2instance', (el: HTMLElement) => {
    ApiC.post('instance', {action: el.dataset.target as Action}).then(() => reloadElements(['bruteforceDiv']));
  });

  on('create-team', (_, event: Event) => {
    event.preventDefault();
    const form = document.getElementById('createTeamForm') as HTMLFormElement;
    const params = collectForm(form);
    const content = String(params['name'] ?? '').trim();
    ApiC.post(Model.Team, {name: content}).then(() => {
      hideModal('#createTeamModal');
      form.reset();
      reloadElements(['teamsDiv', 'create-user-team']);
    });
  });

  on('patch-team-sysadmin', (el: HTMLElement) => {
    const id = el.dataset.id;
    const params = {
      'name': (document.getElementById('teamName_' + id) as HTMLInputElement).value,
      'orgid': (document.getElementById('teamOrgid_' + id) as HTMLInputElement).value,
      'visible': (document.getElementById('teamVisible_' + id) as HTMLSelectElement).value,
    };
    ApiC.patch(`${Model.Team}/${id}`, params);
  });

  on('destroy-team', (el: HTMLElement) => {
    ApiC.delete(`${Model.Team}/${el.dataset.id}`).then(() => el.parentElement.parentElement.remove());
  });

  on('patch-announcement', (el: HTMLElement) => {
    const input = (document.getElementById(el.dataset.inputid) as HTMLInputElement);
    if (el.dataset.operation === 'clear') {
      input.value = '';
    }
    const params = {};
    params[input.name] = input.value;
    ApiC.patch(Model.Config, params);
  });

  on('clear-password', (el: HTMLElement) => {
    const key = `${el.dataset.target}_password`;
    const params = {};
    params[key] = null;
    ApiC.patch(Model.Config, params)
      .then(() => reloadElements([el.dataset.reload]));
  });

  on('patch-policy', (el: HTMLElement) => {
    let content = tinymce.get(el.dataset.textarea).getContent();
    if (el.dataset.operation === 'clear') {
      content = '';
    }
    const params = {};
    params[el.dataset.confname] = content;
    ApiC.patch(Model.Config, params);
  });

  on('destroy-idp', (el: HTMLElement) => {
    if (confirm(i18next.t('generic-delete-warning'))) {
      ApiC.delete(`idps/${el.dataset.id}`).then(() => reloadElements(['idpsDiv']));
    }
  });

  on('patch-onboarding-email', (el: HTMLElement) => {
    const key = el.dataset.target;
    ApiC.patch(Model.Config, {
      [key]: tinymce.get(key).getContent(),
    });
  });

  on('display-idp-modal', (el: HTMLElement) => {
    ApiC.getJson(`${Model.Idp}/${el.dataset.id}`).then(idp => {
      (document.getElementById('idpModal_name') as HTMLInputElement).value = idp.name;
      (document.getElementById('idpModal_entityid') as HTMLInputElement).value = idp.entityid;
      (document.getElementById('idpModal_email_attr') as HTMLInputElement).value = idp.email_attr;
      (document.getElementById('idpModal_fname_attr') as HTMLInputElement).value = idp.fname_attr;
      (document.getElementById('idpModal_lname_attr') as HTMLInputElement).value = idp.lname_attr;
      (document.getElementById('idpModal_team_attr') as HTMLInputElement).value = idp.team_attr;
      (document.getElementById('idpModal_orgid_attr') as HTMLInputElement).value = idp.orgid_attr;
      (document.getElementById('idpModal_orcid_attr') as HTMLInputElement).value = idp.orcid_attr;
      document.getElementById('idpModalSaveButton').dataset.id = idp.id;
      showModalAndFocusFirstInput('#idpModal');
    });
  });

  on('display-idp-certs-modal', (el: HTMLElement) => {
    ApiC.getJson(`${Model.Idp}/${el.dataset.id}/certs`).then(certs => {
      renderCerts(certs);
      // add idp id to Add cert/endpoint save button
      document.getElementById('idpCertsModalSaveButton').dataset.idp = el.dataset.id;
      document.getElementById('idpCertsModalDeleteButton').dataset.idp = el.dataset.id;
      const deleteACertificateToggleBtn = document.getElementById('deleteACertificateToggleBtn');
      deleteACertificateToggleBtn.removeAttribute('disabled');
      if (certs.length === 0) {
        deleteACertificateToggleBtn.setAttribute('disabled', 'disabled');
        deleteACertificateToggleBtn.nextElementSibling.setAttribute('hidden', 'hidden');
      }
      showModal('#idpModal_certs', { keepInPlace: true });
    });
  });

  on('display-idp-endpoints-modal', (el: HTMLElement) => {
    ApiC.getJson(`${Model.Idp}/${el.dataset.id}/endpoints`).then(endpoints => {
      renderEndpoints(endpoints);
      document.getElementById('idpEndpointsModalSaveButton').dataset.idp = el.dataset.id;
      document.getElementById('idpEndpointsModalDeleteButton').dataset.idp = el.dataset.id;
      const deleteAnEndpointToggleBtn = document.getElementById('deleteAnEndpointToggleBtn');
      deleteAnEndpointToggleBtn.removeAttribute('disabled');
      if (endpoints.length === 0) {
        deleteAnEndpointToggleBtn.setAttribute('disabled', 'disabled');
        deleteAnEndpointToggleBtn.nextElementSibling.setAttribute('hidden', 'hidden');
      }
      showModal('#idpModal_endpoints', { keepInPlace: true });
    });
  });

  on('save-idp', (el: HTMLElement, event: Event) => {
    // prevent form submission
    event.preventDefault();
    try {
      const form = document.getElementById('idpForm');
      const params = collectForm(form);
      clearForm(form);
      if (el.dataset.id) { // PATCH IDP
        // remove the id from the modal so clicking "Add new" won't edit the previously edited IDP
        ApiC.patch(`${Model.Idp}/${el.dataset.id}`, params).then(() => {
          document.getElementById('idpModalSaveButton').dataset.id = '';
          reloadElements(['idpsDiv']);
        });
      } else { // CREATE IDP
        ApiC.post(Model.Idp, params).then(() => {
          reloadElements(['idpsDiv']);
        });
      }
    } catch (e) {
      notify.error(e);
      return;
    }
  });

  on('save-idps-source', (el: HTMLElement) => {
    const url = el.parentElement.parentElement.querySelector('input').value.trim();
    ApiC.post(`${Model.IdpsSources}`, {url: url}).then(() => reloadElements(['idpsSourcesDiv']));
  });

  on('save-idp-submodel', (el: HTMLElement, event: Event) => {
    event.preventDefault();
    const submodel = el.dataset.submodel;
    try {
      const form = document.getElementById(`idpForm_${submodel}`);
      const params = collectForm(form);
      ApiC.post(`${Model.Idp}/${el.dataset.idp}/${submodel}`, params).then(() => {
        clearForm(form);
        hideModal(`#idpModal_${submodel}`);
      });
    } catch (e) {
      notify.error(e);
      return;
    }
  });

  on('delete-idp-submodel', (el: HTMLElement, event: Event) => {
    event.preventDefault();
    const submodel = el.dataset.submodel;
    try {
      const form = document.getElementById(`idpDeleteForm_${submodel}`);
      const params = collectForm(form);
      ApiC.delete(`${Model.Idp}/${el.dataset.idp}/${submodel}/${params[submodel.slice(0, -1)]}`).then(() => hideModal(`#idpModal_${submodel}`));
    } catch (e) {
      notify.error(e);
      return;
    }
  });

  on('refresh-idps-source', (el: HTMLElement) => {
    const button = el as HTMLButtonElement;
    button.disabled = true;
    ApiC.patch(`${Model.IdpsSources}/${el.dataset.id}`, {action: Action.Replace})
      .then(() => reloadElements(['idpsSourcesDiv', 'idpsDiv']))
      .finally(() => button.disabled = false);
  });

  on('enable-idps-with-source', (el: HTMLElement) => {
    ApiC.patch(`${Model.IdpsSources}/${el.dataset.id}`, {action: Action.Validate}).then(() => reloadElements(['idpsSourcesDiv', 'idpsDiv']));
  });

  on('disable-idps-with-source', (el: HTMLElement) => {
    ApiC.patch(`${Model.IdpsSources}/${el.dataset.id}`, {action: Action.Finish}).then(() => reloadElements(['idpsSourcesDiv', 'idpsDiv']));
  });

  on('create-ontology-provider', () => {
    const nameInput = document.getElementById('newOntologyProviderName') as HTMLInputElement;
    const urlInput = document.getElementById('newOntologyProviderUrl') as HTMLInputElement;
    ApiC.post(Model.OntologyProviders, {name: nameInput.value.trim(), base_url: urlInput.value.trim()})
      .then(() => reloadElements(['ontologyProvidersDiv']));
  });

  on('test-ontology-provider', (el: HTMLElement) => {
    const button = el as HTMLButtonElement;
    button.disabled = true;
    ApiC.patch(`${Model.OntologyProviders}/${el.dataset.id}`, {action: Action.Test})
      .finally(() => button.disabled = false);
  });

  on('clear-ontology-provider-cache', (el: HTMLElement) => {
    ApiC.patch(`${Model.OntologyProviders}/${el.dataset.id}`, {action: Action.Replace});
  });

  on('destroy-ontology-provider', (el: HTMLElement) => {
    if (!confirm(i18next.t('generic-delete-warning'))) {
      return;
    }
    ApiC.delete(`${Model.OntologyProviders}/${el.dataset.id}`).then(() => reloadElements(['ontologyProvidersDiv']));
  });

  on('delete-idps-source', (el: HTMLElement) => {
    ApiC.delete(`${Model.IdpsSources}/${el.dataset.id}`).then(() => reloadElements(['idpsSourcesDiv', 'idpsDiv']));
  });

  on('toggle-histograms', async (el: HTMLElement) => {
    const histDiv = document.getElementById('histograms');
    histDiv.toggleAttribute('hidden');
    toggleIcon(el, histDiv.hasAttribute('hidden'));
    const data = await ApiC.getJson('info?hist=1');
    const plot = (el: HTMLElement, rows) => {
      el.innerHTML = '';
      rows.forEach(row => {
        const div = document.createElement('div');
        div.classList.add('bar');
        div.setAttribute('style', `--v: ${row.total};  --label:"${row.bucket_start} | ${row.total}";`);
        el.appendChild(div);
      });
    };
    ['experiments', 'items', 'users'].forEach(kind => plot(document.getElementById(`histDiv_${kind}`), data[kind]));
  });
  document.querySelectorAll('[data-action="load-file-on-change"]').forEach(input => {
    input.addEventListener('change', (event) => {
      const el = (event.target as HTMLInputElement);
      const file = el.files[0];
      const reader = new FileReader();
      reader.readAsText(file);
      reader.onload = function() {
        try {
          const target = (document.getElementById(el.dataset.target) as HTMLInputElement);
          target.value = (reader.result as string);
          // trigger blur so it is saved if it is a save trigger
          target.dispatchEvent(new Event('blur'));
        } catch (error) {
          notify.error(error);
        }
      };
    });
  });

  getEditor().init('sysconfig');
}
