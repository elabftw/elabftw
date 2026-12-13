<?php

/**
 * @author Nicolas CARPi <nico-git@deltablot.email>
 * @copyright 2023 Nicolas CARPi
 * @see https://www.elabftw.net Official website
 * @license AGPL-3.0
 * @package elabftw
 */

declare(strict_types=1);

namespace Elabftw\Elabftw;

use Elabftw\Enums\Language;
use Elabftw\Traits\TwigTrait;
use League\Flysystem\FilesystemOperator;

use function _;
use function bind_textdomain_codeset;
use function bindtextdomain;
use function dirname;
use function putenv;
use function setlocale;
use function textdomain;
use function sprintf;
use function ngettext;

/**
 * This class is used to generate the translations files for i18next (javascript)
 * Use it with: bin/console dev:i18n4js
 */
final class i18n4Js
{
    use TwigTrait;

    public function __construct(private FilesystemOperator $fs) {}

    public function generate(): void
    {
        foreach (Language::cases() as $lang) {
            $this->generateTsFile($lang);
        }
    }

    private function getTerms(): array
    {
        return array(
            '2FA' => _('2FA'),
            'accessibility' => _('Accessibility'),
            'action' => _('Action'),
            'actor' => _('Actor'),
            'add' => _('Add'),
            'add-column-from-custom-field' => _('Add a column from custom field'),
            'add-compound' => _('Add compound'),
            'add-task' => _('Add task'),
            'add-team' => _('Add team'),
            'add-to-team' => _('Add selected users to team'),
            'add-user-error' => _('Use the autocompletion menu to add users.'),
            'approve' => _('Approve'),
            'archive-user' => _('Archive user'),
            'archive-user-description' => _('Archiving a user means their account will be disabled. This action is reversible.'),
            'association-date' => _('Association date'),
            'audit-logs-max' => _('Only the {{num}} most recent events can be shown here. Use the API with the offset parameter to read older events.'),
            'audit-logs-recent' => _('Only the {{num}} most recent events are loaded.'),
            'auto-size-columns' => _('Auto-size columns'),
            'background-color' => _('Background color'),
            'back-to-top' => _('Back to top'),
            'booking-cancel-confirm' => _('Cancel this booking request?'),
            'booking-every-day' => _('Every day'),
            'booking-every-month' => _('Every month'),
            'booking-every-week' => _('Every week'),
            'booking-last-occurrence' => _('Last occurrence: {{date}}'),
            'booking-no-requests' => _('No booking requests found.'),
            'booking-occurrences' => _('Occurrences: {{num}}'),
            'reason' => _('Reason'),
            'reject' => _('Reject'),
            'booking-rejection-reason' => _('Reason for rejection (optional)'),
            'requested-by' => _('Requested by'),
            'booking-recurring' => _('This is a recurring event'),
            'booking-repeats-every' => _('Interval: {{interval}}'),
            'booking-on-weekdays' => _('On {{days}}'),
            'approved' => _('Approved'),
            'overdue' => _('Overdue'),
            'pending-approval' => _('Pending approval'),
            'rejected' => _('Rejected'),
            'booking-when' => _('When'),
            'can-manage-compounds' => _('Can manage compounds'),
            'can-manage-inventory-locations' => _('Can manage inventory locations'),
            'can-manage-users2teams' => _('Can manage users to teams'),
            'cancel' => _('Cancel'),
            'categories' => _('Categories'),
            'category' => _('Category'),
            'clear' => _('Clear'),
            'click-to-edit' => _('Click to edit'),
            'check-required' => _('Please check required fields.'),
            'container-batch-report-stored' => _('{{stored, number}} of {{planned, number}} containers stored'),
            'container-batch-report-summary' => _('Stored {{count, number}} of {{total, number}} entries in full. {{failed, number}} entries need attention:'),
            'container-batch-summary' => _('{{entries, number}} entries × {{perEntry, number}} containers = {{total, number}} containers total'),
            'copy' => _('Copy'),
            'copied' => _('Copied to clipboard.'),
            'comment' => _('Comment'),
            'comment-add' => _('Add a comment'),
            'confirm-clear-spreadsheet' => _('Discard current spreadsheet? All unsaved changes will be lost.'),
            'content' => _('Content'),
            'custom-id' => _('Custom ID'),
            'custom-id-in-use' => _('Custom ID is already used! Try another one.'),
            'created-at' => _('Created at'),
            'created-on' => _('Created on'),
            'create-resource-from-template' => _('Create resource from template'),
            'create-experiment-from-template' => _('Create experiment from template'),
            'create-new-category' => _('Create new category: {{name}}'),
            'create-new-status' => _('Create new status: {{name}}'),
            'disable' => _('Disable'),
            'disabled' => _('Disabled'),
            'disabled-for-non-admin' => _('Disabled for non-admin users'),
            'current-edit' => _('Currently editing'),
            'custom-fields' => _('Custom fields'),
            'delete' => _('Delete'),
            'delete-success' => _('Deleted successfully'),
            'displayed-custom-fields' => _('Displayed custom fields'),
            'done' => _('Done'),
            'dropzone-upload-area' => _('Drop files here to upload'),
            'dropzone-filesize-limit' => _('File size limit:'),
            'edit' => _('Edit'),
            'edit-compound' => _('Edit compound'),
            'editing-metadata' => _('You are currently editing the metadata attached to this entry.'),
            'email-sent-to-x' => _('Email sent to {{num, number}} users.'),
            'email' => _('Email'),
            'enable' => _('Enable'),
            'enabled' => _('Enabled'),
            'enable-permission' => _('You must allow at least one permission setting.'),
            'encryption' => _('Encryption'),
            'entity-default-title' => _('Untitled'),
            'entity-delete-warning' => _('The selected item(s) and all associated data will be permanently deleted. This cannot be undone. Are you sure?'),
            'entity-patch-multi-warning' => _('Modified {{count, number}} entries, but {{failed, number}} entries could not be modified. They have been marked in red.'),
            'entries-processed' => _('{{num, number}} entries processed'),
            'error' => _('Error'),
            'error-approver-required' => _('Select at least one approver.'),
            'error-booking-requests-load' => _('Could not load booking requests.'),
            'error-no-filename' => _('File name is missing.'),
            'error-fetch-request' => _('There was an error while fetching the requested data: {{error}}'),
            'error-parsing-metadata' => _('There was an error while parsing metadata (custom fields). Full error has been logged to the browser console.'),
            'excellent-accessibility' => _('Excellent accessibility'),
            'existing-ror-associations' => _('Existing ROR associations'),
            'experiment' => ngettext('Experiment', 'Experiments', 1),
            'experiment-template' => _('Experiment template'),
            'export' => _('Export'),
            'export-success' => _('Export successful.'),
            'file-size' => _('File size'),
            'filename' => _('Filename'),
            'firstname' => _('Firstname'),
            'format' => _('Format'),
            'good-accessibility' => _('Good accessibility'),
            'id' => _('Id'),
            'illegal-action' => _('This action cannot apply to current selection'),
            'is-admin' => _('Is Admin'),
            'is-archived' => _('Is Archived'),
            'is-owner' => _('Is Owner'),
            'is-restricted' => _('Restricted user'),
            'is-sysadmin' => _('Is Sysadmin'),
            'item' => ngettext('Resource', 'Resources', 1),
            'item-type' => _('Resource template'),
            'label' => _('Label'),
            'last-login' => _('Last login'),
            'lastname' => _('Lastname'),
            'file-imported' => _('File imported successfully'),
            'file-too-large' => _('Error: file is too large!'),
            'filter-by-category' => _('Filter by category'),
            'form-validation-error' => _('Error validating the form.'),
            'generic-delete-warning' => _('Delete this?'),
            'hide-deleted' => _('Hide deleted'),
            'filter-delete-warning' => _('Remove this filter?'),
            'fit-columns-to-table' => _('Fit columns to table'),
            'import' => _('Import'),
            'import-spreadsheet' => _('Import a spreadsheet (xls, csv, ods, ...)'),
            // import errors often print html content
            'import-error' => _('Error during import. Please check the console for more information.'),
            'info-deleted-entries' => _('Are you sure you want to delete {{count, number}} {{entity, string}}?'),
            'info-deleted-entry' => _('Are you sure you want to delete this {{entry, string}}?'),
            'insufficent-contrast' => _('Insufficient contrast'),
            'invalid-info' => _('Invalid syntax or information provided.'),
            'is-locked' => _('Is locked'),
            'large-text-only' => _('Large text only'),
            'last-modified-at' => _('Last modified at'),
            'load-all-events' => _('Load all events'),
            'loading' => _('Loading'),
            'link-delete-warning' => _('Delete this link?'),
            'location-name' => _('Location name'),
            'manage-categories' => _('Manage categories'),
            'manage-status' => _('Manage status'),
            'max-custom-field-columns' => _('You can display up to {{max}} custom fields.'),
            'modified-at' => _('Modified at'),
            // https://www.i18next.com/translation-function/formatting
            'multi-changes-confirm' => _('Apply to {{num, number}} entries?'),
            'name' => _('Name'),
            'new-spreadsheet' => _('New spreadsheet'),
            'new-version' => _('A new version is available!'),
            'next-step' => _('Next step'),
            'no-custom-field-found' => _('No custom field found.'),
            'no-self-links' => _('Linking an item to itself is not allowed. Please select a different target.'),
            'not-found' => _('No matching result found.'),
            'no-rors' => _('No ROR associated yet.'),
            'no-webhooks' => _('No webhook configured yet.'),
            'not-set' => _('Not set'),
            'no-tasks-yet' => _('No tasks yet.'),
            'nothing-selected' => _('Nothing selected!'),
            'nothing-to-export' => _('Nothing to export!'),
            'now' => _('Now'),
            'number-of-entries' => _('Number of entries'),
            'oc-version-warning' => _('Warning: current OpenCloning version is incompatible with this version of eLabFTW.'),
            'onboarding-email-sent' => _('Onboarding email(s) will soon be sent.'),
            'only-a-sysadmin' => _('Only a Sysadmin can modify this.'),
            'other' => _('Other'),
            'owner' => _('Owner'),
            'ownership-transfer' => _('Your entry has been successfully transferred to the selected user.'),
            'parent-entry' => _('Parent entry'),
            'organisation-name' => _('Organisation name'),
            'please-wait' => _('Please wait…'),
            'rating' => _('Rating'),
            'read-release-notes' => _('Read release notes'),
            'readonly' => _('Read-only'),
            'refresh' => _('Refresh'),
            'remove' => _('Remove'),
            'remove-column' => _('Remove column'),
            'rename-column' => _('New title for the column'),
            'replace-edited-file' => _('Do you want to replace the file on the server with this edit?'),
            'reaction-absolute' => _('absolute'),
            'reaction-actual' => _('Actual'),
            'reaction-amount' => _('Amount'),
            'reaction-component' => _('Component'),
            'reaction-equivalents' => _('Equivalents'),
            'reaction-isolated-yield' => _('Isolated yield'),
            'reaction-molar-mass' => _('Molar mass'),
            'reaction-planned' => _('Planned'),
            'reaction-role' => _('Role'),
            'reaction-role-catalyst' => _('Catalyst'),
            'reaction-role-intermediate' => _('Intermediate'),
            'reaction-role-product' => _('Product'),
            'reaction-role-reactant' => _('Reactant'),
            'reaction-role-reagent' => _('Reagent'),
            'reaction-role-solvent' => _('Solvent'),
            'reaction-scheme' => _('Reaction scheme'),
            'reaction-yield-basis' => _('yield basis'),
            'reactions' => _('Reactions'),
            'replace-existing' => _('Overwrite original file'),
            'request-filename' => _('Enter name of the file'),
            'reset' => _('Reset'),
            'resource-not-found' => _('Nothing to show with this id'),
            'restore-default-layout' => _('Restore default layout'),
            'restore-default-theme-colors' => _('Restore default theme colors'),
            'revisions-error' => _('Select two revisions to compare them.'),
            'ror-description' => _('These RORs apply to the whole instance and are inherited by all teams.'),
            'ror-description-team' => _('These RORs apply only to the current team.'),
            'ror-description-user' => _('These RORs apply only to your account.'),
            'ror-input-label' => _('Add Research Organization Registry (ROR) identifier'),
            'ror-input-title' => sprintf(_('Enter a valid 9-character ROR ID, for example 04t0gwh46 or %s'), 'https://ror.org/04t0gwh46'),
            'save' => _('Save'),
            'save-and-go-back' => _('Save and go back'),
            'save-attachment' => _('Save as attachment'),
            'saved' => _('Saved'),
            'search' => _('Search'),
            'search-custom-fields' => _('Search custom fields'),
            'select-resource' => _('Select a resource'),
            'session-expiring' => _('Your session will expire soon due to inactivity.'),
            'session-expiring-title' => _('eLabFTW session expiring'),
            'show-archived' => _('Show archived'),
            'show-deleted' => _('Show deleted'),
            'show-other-teams-categories' => _('Show categories from other teams'),
            'show-other-teams-owners' => _('Show owners from other teams'),
            'show-other-teams-status' => _('Show status from other teams'),
            'signed-by' => _('Signed by'),
            'signing' => _('Signing'),
            'sort-by-column' => _('Sort by column'),
            'started-on' => _('Started on'),
            'state' => _('State'),
            'state-archived' => _('Archived'),
            'state-deleted' => _('Deleted'),
            'state-normal' => _('Normal'),
            'state-normal-or-archived' => _('Normal or Archived'),
            'status' => _('Status'),
            'step-delete-warning' => _('Delete this step?'),
            'step-unfinish-warning' => _('Are you sure you want to undo this step?'),
            'storage-batch-full-notice' => _('Not enough room here for every selected entry'),
            'storage-full' => _('Full'),
            'storage-holds-no-containers' => _('Holds no containers'),
            'storage-inventory-location' => _('Inventory location'),
            'storage-occupancy-capacity-title' => _('Containers stored here, out of the maximum this location accepts'),
            'storage-occupancy-title' => _('Containers already stored here'),
            'storage-qty-input' => _('Number of containers for {{name}}'),
            'storage-qty-minus' => _('Decrease containers for {{name}}'),
            'storage-qty-plus' => _('Increase containers for {{name}}'),
            'tag-delete-warning' => _('Delete this tag?'),
            'tags' => _('Tags'),
            'table-options' => _('Table options'),
            'target-user' => _('Target user'),
            'team' => _('Team'),
            'teams' => _('Teams'),
            'template-entries-updated' => _('{{updated, number}} entries updated; {{skipped, number}} entries skipped.'),
            'template-title' => _('Template title'),
            'text-color' => _('Text color'),
            'is-timestamped' => _('Is timestamped'),
            'timestamped-by' => _('Timestamped by'),
            'title' => _('Title'),
            'today' => _('Today'),
            'toggle-pin' => _('Toggle pin'),
            'type-3-chars' => _('At least 3 characters are required to search'),
            'unarchive-and-add-to-team' => _('Unarchive and add to team {{team, string}}'),
            'undefined-group' => _('Undefined group'),
            'unarchive-user' => _('Unarchive user'),
            'unarchive-user-description' => _('Unarchiving a user means their account will be restored. This action is reversible.'),
            'upload-file-comment' => _('File comment'),
            'userid' => _('Userid'),
            'users' => _('Users'),
            'valid-until' => _('Valid until'),
            'validated' => _('Validated'),
            'value' => _('Value'),
            'view-template' => _('View template'),
            'view-upgrade-guide' => _('View upgrade guide'),
            'webhook-add' => _('Add webhook'),
            'webhook-consecutive-failures' => _('Consecutive failures: {{num, number}}'),
            'webhook-disabled-failures' => _('Disabled after repeated failures'),
            'webhook-edit' => _('Edit webhook'),
            'webhook-event-experiment-created' => _('Experiment created'),
            'webhook-event-experiment-status-changed' => _('Experiment status changed'),
            'webhook-event-experiment-updated' => _('Experiment updated'),
            'webhook-event-item-created' => _('Resource created'),
            'webhook-event-item-status-changed' => _('Resource status changed'),
            'webhook-event-item-updated' => _('Resource updated'),
            'webhook-events' => _('Events'),
            'webhook-last-error' => _('Last error: {{error}}'),
            'webhook-secret' => _('Signing secret'),
            'webhook-secret-help' => _('Use it in the receiving application to verify that a delivery comes from this instance.'),
            'webhook-url' => _('URL'),
            'webhooks' => _('Webhooks'),
            'webhooks-description' => _('These webhooks receive events for all entries of the instance.'),
            'webhooks-description-team' => _('These webhooks only receive events for entries of the team.'),
            'webhooks-description-user' => _('These webhooks only receive events for entries you own.'),
        );
    }

    /**
     * Configure gettext domain and generate a file
     * @psalm-suppress UnusedFunctionCall
     */
    private function generateTsFile(Language $language): void
    {
        $locale = $language->value . '.utf8';
        $domain = 'messages';
        putenv("LC_ALL=$locale");
        setlocale(LC_ALL, $locale);
        bindtextdomain($domain, dirname(__DIR__, 2) . '/src/langs');
        bind_textdomain_codeset($domain, 'UTF-8');
        textdomain($domain);

        $Twig = $this->getTwig(true);
        $out = $Twig->render('ts-lang.ts.twig', array('terms' => $this->getTerms()));
        $this->fs->write($language->value . '.ts', $out);
    }
}
