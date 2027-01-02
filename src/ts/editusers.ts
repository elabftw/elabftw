/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2012, 2022 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */
import i18next from './i18n';
import { clearForm, collectForm, delayConfirmation, getInput, populateUserModal, reloadElements } from './misc';
import { ApiC } from './api';
import { Action, Model } from './interfaces';
import { hideModal, onModalEvent, onModalEventOnce, showModal, toggleModal } from './modal';
import { notify } from './notify';
import { core } from './core';
import { clearLocalStorage } from './localStorage';
import { showTab } from './tabbed-sections';
import './users-table';

const editUserModal = document.getElementById('editUserModal');
const editUserForm = document.getElementById('editUserInputs') as HTMLFormElement;
const unsavedWarning = document.getElementById('editUserUnsavedChanges');

function changedUserInputs(): HTMLInputElement[] {
  return Array.from(editUserForm.querySelectorAll<HTMLInputElement>('input:not(:disabled)'))
    .filter(input => input.type === 'checkbox'
      ? input.checked !== input.defaultChecked
      : input.value !== input.defaultValue);
}

function updateUnsavedWarning(): void {
  const changes = changedUserInputs();
  unsavedWarning.hidden = changes.length === 0;
  // Save sends the changes of every tab: flag the tabs holding some, as they are out of sight once another tab is shown
  editUserModal.querySelectorAll<HTMLElement>('[role="tab"]').forEach(tab => {
    const pane = document.getElementById(tab.getAttribute('aria-controls'));
    tab.classList.toggle('has-unsaved-changes', changes.some(input => pane?.contains(input)));
  });
}

editUserForm.addEventListener('input', updateUnsavedWarning);
// an invalid field on a hidden tab cannot be focused nor show its message: bring its tab forward first
// invalid does not bubble, hence the capture
editUserForm.addEventListener('invalid', event => {
  const pane = (event.target as HTMLElement).closest('[role="tabpanel"]');
  const tab = pane ? document.getElementById(pane.getAttribute('aria-labelledby')) : null;
  if (tab?.dataset.tab) showTab(tab.dataset.tab);
}, true);
onModalEvent(editUserModal, 'shown', updateUnsavedWarning);

editUserForm.addEventListener('submit', async event => {
  event.preventDefault();
  if (editUserModal.inert) return;
  const endpoint = `${Model.User}/${editUserModal.dataset.userid}`;
  const changes = changedUserInputs();
  try {
    const values = collectForm(editUserForm);
    editUserModal.inert = true;
    const profile = changes.filter(input => !input.dataset.team);
    if (profile.length) {
      const params = Object.fromEntries(profile.map(({ name }) => [name, values[name]]));
      await ApiC.patch(endpoint, { ...params, notifOnSaved: 0 });
      profile.forEach(input => {
        input.defaultValue = input.value;
        input.defaultChecked = input.checked;
      });
    }

    // Save archives last so edits in those teams still have the original permissions.
    const isArchiving = (input: HTMLInputElement) => input.dataset.target === 'is_archived' && input.checked;
    const switches = changes.filter(input => input.dataset.team)
      .sort((a, b) => Number(isArchiving(a)) - Number(isArchiving(b)));
    for (const input of switches) {
      const { team, target, selfDemotionMessage } = input.dataset;
      await ApiC.patch(endpoint, {
        action: Action.PatchUser2Team,
        team,
        target,
        content: Number(values[input.name] === 'on'),
        notifOnSaved: 0,
      });
      input.defaultChecked = input.checked;
      if (input.checked && selfDemotionMessage) {
        input.disabled = true;
        input.parentElement.classList.add('disabled');
        input.parentElement.title = selfDemotionMessage;
      }
    }
  } catch {
    // ApiC reports failed writes. Keep the remaining edits staged for retry.
    return;
  } finally {
    editUserModal.inert = false;
    updateUnsavedWarning();
    if (changedUserInputs().length < changes.length) document.dispatchEvent(new CustomEvent('dataReload'));
  }
  if (changes.length) notify.success();
  hideModal(editUserModal);
});

document.getElementById('container')?.addEventListener('click', async (event) => {
  const el = (event.target as HTMLElement).closest<HTMLElement>('[data-action]');
  if (!el) return;
  let userid = document.getElementById('editUserModal')?.dataset.userid;
  if (!userid) {
    userid = el.dataset.userid;
  }
  // CREATE USER
  if (el.matches('[data-action="create-user"]')) {
    event.preventDefault();
    el.setAttribute('disabled', 'disabled');

    try {
      const form = document.getElementById('createUserForm') as HTMLFormElement;
      const values = collectForm(form);
      if (el.dataset.checkArchived === '1') {
        // look for an archived user with the same email address
        const matchedArchivedUsers = [];
        const archivedUsers = await ApiC.getJson('users', { onlyArchived: 1, q: values['email'] });
        archivedUsers.forEach(user => {
          if (user.email === values['email']) {
            matchedArchivedUsers.push(user);
          }
        });
        if (matchedArchivedUsers.length > 0) {
          const archivedUsersFoundList = (document.getElementById('archivedUsersFoundList') as HTMLUListElement);
          // clear results from a previous search
          archivedUsersFoundList.replaceChildren();
          matchedArchivedUsers.forEach(user => {
            const archivedUser = document.createElement('li');
            archivedUser.textContent = `${user.fullname} (${user.email})`;
            archivedUser.classList.add('list-group-item');
            const btn = document.createElement('button');
            btn.classList.add('btn', 'btn-secondary', 'ml-3');
            btn.dataset.action = 'unarchive-and-add-to-team';
            btn.dataset.userid = user.userid;
            // on admin panel, team select is disabled, so collectForm doesn't pickup the value
            if (typeof(values['team']) !== 'undefined') {
              btn.dataset.team = values['team'];
            }
            const teamSelect = document.getElementById('create-user-team') as HTMLSelectElement;
            const team = teamSelect.options[teamSelect.selectedIndex].text;
            btn.textContent = i18next.t('unarchive-and-add-to-team', { team: team });
            archivedUser.append(btn);
            archivedUsersFoundList.append(archivedUser);
          });
          document.getElementById('archivedUsersFound').removeAttribute('hidden');
          return;
        }
      }

      await ApiC.post('users', values).then(() => {
        // use form.reset() so user-invalid pseudo-class isn't present
        form.reset();
        document.getElementById('archivedUsersFound').setAttribute('hidden', 'hidden');
        document.dispatchEvent(new CustomEvent('dataReload'));
      });
    } catch {
      // errors are already handled by form validation & ApiC
    } finally {
      el.removeAttribute('disabled');
    }

  // CREATE USER(s) FROM REMOTE DIRECTORY
  } else if (el.matches('[data-action="create-user-from-remote"]')) {
    // the users are in a table row, we need to collect all the rows that are selected
    const selected = document.getElementById('remoteDirectoryUsersTable').querySelectorAll('input[type="checkbox"]:checked');
    const users = [];
    const team = (document.getElementById('remoteUserTeam') as HTMLSelectElement).value;
    const usergroup = (document.getElementById('remoteUserIsAdmin') as HTMLInputElement).checked ? 2 : 4;
    selected.forEach(box => {
      const row = box.parentNode.parentNode as HTMLTableRowElement;
      users.push({
        'firstname': row.cells[1].innerText,
        'lastname': row.cells[2].innerText,
        'email': row.cells[3].innerText,
        'orgid': row.cells[4].innerText,
        'team': team,
        'usergroup': usergroup,
      });
      row.remove();
    });
    users.forEach(user => {
      ApiC.post('users', {...user}).then(() => document.dispatchEvent(new CustomEvent('dataReload')));
    });

  // UNARCHIVE AND ADD TO TEAM
  } else if (el.matches('[data-action="unarchive-and-add-to-team"]')) {
    ApiC.patch(`${Model.User}/${el.dataset.userid}`, {action: Action.Lock}).then(() => {
      const params = {action: Action.Add};
      if (el.dataset.team) {
        params['team'] = el.dataset.team;
      }
      ApiC.patch(`${Model.User}/${el.dataset.userid}`, params).then(() => {
        document.getElementById('archivedUsersFound').remove();
        document.dispatchEvent(new CustomEvent('dataReload'));
      });
    });

  // REMOVE 2FA
  } else if (el.matches('[data-action="remove-user-2fa"]')) {
    ApiC.patch(`users/${userid}`, {action: Action.Disable2fa}).then(() => {
      document.dispatchEvent(new CustomEvent('dataReload'));
      toggleModal('#editUserModal');
    });

  // VALIDATE USER
  } else if (el.matches('[data-action="validate-user"]')) {
    ApiC.patch(`users/${userid}`, {action: Action.Validate})
      .then(() => {
        document.dispatchEvent(new CustomEvent('dataReload'));
        reloadElements(['unvalidatedUsersBox']);
      });
  // SET PASSWORD (from sysadmin page)
  } else if (el.matches('[data-action="reset-user-password"]')) {
    const form = document.getElementById('resetUserPasswordForm');
    const params = collectForm(form);
    // because we're sysadmin, we don't need to provide the current_password parameter
    ApiC.patch(`users/${userid}`, {action: Action.UpdatePassword, password: params['resetPassword']}).then(() => {
      toggleModal('#editUserModal');
      clearForm(form);
    });

  // IMPERSONATE USER
  } else if (el.matches('[data-action="impersonate-user"]')) {
    if (!userid || !confirm(el.dataset.confirm)) {
      return;
    }
    // a regular form POST so the server can change the session and redirect us
    const form = document.createElement('form');
    form.method = 'post';
    form.action = '/app/controllers/ImpersonationController.php';
    form.hidden = true;
    const fields = {
      csrf: document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') ?? '',
      action: 'start',
      userid: userid,
    };
    Object.entries(fields).forEach(([name, value]) => {
      const input = document.createElement('input');
      input.type = 'hidden';
      input.name = name;
      input.value = value;
      form.appendChild(input);
    });
    document.body.appendChild(form);
    clearLocalStorage();
    form.submit();

  // DESTROY USER
  } else if (el.matches('[data-action="destroy-user"]')) {
    if (confirm('Are you sure you want to remove permanently this user and all associated data?')) {
      ApiC.delete(`users/${userid}`)
        .then(() => {
          reloadElements(['unvalidatedUsersBox']).then(() => {
            hideModal('#editUserModal');
            document.dispatchEvent(new CustomEvent('dataReload'));
          });
        });
    }
  // ADD USER TO TEAM
  } else if (el.matches('[data-action="create-user2team"]')) {
    const selectEl = (el.previousElementSibling as HTMLSelectElement);
    const team = parseInt(selectEl.options[selectEl.selectedIndex].value, 10);
    const response = await ApiC.patch(`${Model.User}/${userid}`, {action: Action.Add, team: team});
    await populateUserModal(await response.json(), true);
    updateUnsavedWarning();
    document.dispatchEvent(new CustomEvent('dataReload'));
  } else if (el.matches('[data-action="import-users-in-team"]')) {
    const idList = el.dataset.target.split(',');
    if (!confirm(`Add ${idList.length} user(s) to your team?`)) {
      return;
    }
    const requests = idList.map(userid => ApiC.patch(`${Model.User}/${userid}`, {action: Action.Add, team: core.currentTeam}));
    await Promise.all(requests);
    document.dispatchEvent(new CustomEvent('dataReload'));
  // OPEN REMOVE USER FROM TEAM CONFIRMATION
  } else if (el.matches('[data-action="open-destroy-user2team-modal"]')) {
    const destroyButton = document.getElementById('destroyUser2teamButton') as HTMLButtonElement;
    destroyButton.dataset.teamid = el.dataset.teamid ?? '';
    const firstname = getInput('userInput-firstname').value;
    const lastname = getInput('userInput-lastname').value;
    const email = getInput('userInput-email').value;
    document.getElementById('destroyUser2teamUser').textContent = `${firstname} ${lastname}`.trim() || email;
    document.getElementById('destroyUser2teamTeam').textContent = el.dataset.teamname ?? '';

    const destroyUser2teamModal = '#destroyUser2teamModal';
    onModalEventOnce(editUserModal, 'hidden', () => {
      delayConfirmation(destroyButton);
      showModal(destroyUser2teamModal, { keepInPlace: true });
    });
    onModalEventOnce(destroyUser2teamModal, 'hidden', () => showModal(editUserModal, { keepInPlace: true }));
    hideModal(editUserModal);
  // REMOVE USER FROM TEAM
  } else if (el.matches('[data-action="destroy-user2team"]')) {
    const team = parseInt(el.dataset.teamid ?? '', 10);
    if (!userid || Number.isNaN(team)) {
      return;
    }
    el.setAttribute('disabled', 'disabled');
    try {
      const response = await ApiC.patch(`${Model.User}/${userid}`, {action: Action.Unreference, team});
      await populateUserModal(await response.json(), true);
      document.dispatchEvent(new CustomEvent('dataReload'));
      hideModal('#destroyUser2teamModal');
    } catch (error) {
      el.removeAttribute('disabled');
      notify.error(error);
    }
  }
});
