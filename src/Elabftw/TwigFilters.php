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

use Elabftw\Enums\ApiEndpoint;
use Elabftw\Enums\Currency;
use Elabftw\Enums\EntityType;
use Elabftw\Enums\MessageLevels;
use Elabftw\Enums\Metadata as MetadataEnum;
use Elabftw\Enums\Scope;
use Elabftw\Exceptions\ResourceNotFoundException;
use Elabftw\Models\Users\Users;
use Exception;
use Twig\Markup;

use function is_array;
use function implode;
use function hash;
use function str_split;
use function is_string;
use function json_decode;
use function sprintf;
use function nl2br;
use function _;
use function array_key_exists;
use function in_array;
use function trim;
use function array_values;

/**
 * Twig filters
 */
final class TwigFilters
{
    /**
     * For displaying messages using bootstrap alerts
     * $level can be a string when coming from a twig template
     */
    public static function displayMessage(string $message, string|MessageLevels $level, bool $closable = true): string
    {
        $level = $level instanceof MessageLevels ? $level : MessageLevels::from($level);

        $crossLink = '';
        if ($closable) {
            // xxh3 is super fast and a good fit for this non-cryptographic use case
            $crossLink = sprintf(
                "<a href='#' class='close' data-dismiss='alert' data-action='save-dismiss' data-dismiss-key='%s'>&times;</a>",
                hash('xxh3', $message),
            );
        }

        // "status" role: see WCAG2.1 4.1.3
        // we set it hidden to avoid a flash, js will make it visible or not depending on dismiss key value/presence
        return sprintf(
            "<div role='status' %s class='alert alert-%s'><i class='fa-fw fas %s color-%s'></i>%s %s</div>",
            $closable ? 'hidden' : '',
            $level->toAlertClass(),
            $level->toFaIcon(),
            $level->toAlertClass(),
            $crossLink,
            $message
        );
    }

    public static function toIcon(int $scope): string
    {
        return Scope::toIcon(Scope::from($scope));
    }

    public static function userid2fullname(?int $userid): string
    {
        // maybe user was deleted!
        try {
            $user = new Users((int) $userid);
        } catch (ResourceNotFoundException) {
            return 'Unknown';
        }
        return $user->userData['fullname'];
    }

    /**
     * Process the metadata json string into html, for extra fields view mode
     * @psalm-suppress PossiblyUnusedMethod this method is used in twig templates
     */
    public static function formatMetadata(string $json): string
    {
        try {
            $Metadata = new Metadata($json);
            $extraFields = $Metadata->getExtraFields();
        } catch (Exception $e) {
            return self::displayMessage(Tools::eLabHtmlspecialchars($e->getMessage()), 'ko', false);
        }
        if (empty($extraFields)) {
            return $Metadata->getRaw();
        }

        $final = '';
        $grouped = $Metadata->getGroupedExtraFields();

        foreach ($grouped as $group) {
            if (!array_key_exists('extra_fields', $group)) {
                continue;
            }
            // group list item contains another list with fields
            $final .= sprintf("<div><h4 data-action='toggle-next' data-opened-icon='fa-caret-down' data-closed-icon='fa-caret-right' class='mt-4 d-inline togglable-section-title'><i class='fas fa-caret-down fa-fw mr-2'></i>%s</h4>", Tools::eLabHtmlspecialchars($group['name']));
            $final .= '<ul class="list-group">';
            foreach ($group['extra_fields'] as $field) {
                $final .= '<li class="list-group-item">';
                $newTab = ' target="_blank" rel="noopener"';
                if (($field['open_in_current_tab'] ?? false) === true) {
                    $newTab = '';
                }
                $description = isset($field[MetadataEnum::Description->value])
                    ? sprintf('<span class="smallgray">%s</span>', Tools::eLabHtmlspecialchars($field[MetadataEnum::Description->value]))
                    : '';
                $value = $field[MetadataEnum::Value->value] ?? '';
                $metadataType = $field[MetadataEnum::Type->value] ?? 'text';
                $unit = '';
                if (!empty($field['unit'])) {
                    // a space before the unit so if there are no units we don't have a trailing space
                    $unit = ' ' . Tools::eLabHtmlspecialchars($field['unit']);
                }

                if (is_array($value)) {
                    $html = '';
                    $valueLabels = $field['value_labels'] ?? array();
                    foreach (array_values($value) as $index => $item) {
                        $label = '';
                        if (isset($valueLabels[$index]) && is_string($valueLabels[$index]) && $valueLabels[$index] !== '') {
                            $label = sprintf(
                                '<span class="badge badge-pill badge-light">%s</span><br>',
                                Tools::eLabHtmlspecialchars($valueLabels[$index]),
                            );
                        }
                        $html .= sprintf(
                            '<p>%s%s%s</p>',
                            $label,
                            self::formatMetadataValue($metadataType, $item, $newTab),
                            $unit,
                        );
                    }
                    $value = $html;
                    // the unit was rendered once for each value above
                    $unit = '';
                } else {
                    $value = self::formatMetadataValue($metadataType, $value, $newTab);
                }

                $final .= sprintf(
                    '<h5 class="mb-0">%s</h5>%s<h6>%s%s</h6>',
                    Tools::eLabHtmlspecialchars($field['name']),
                    $description,
                    $value,
                    $unit,
                );
                $final .= '</li>';
            }
            $final .= '</ul></div>';
        }
        return $final . $Metadata->getAnyContent();
    }

    /**
     * Prepare grouped fields for the read-only web view.
     * @psalm-suppress PossiblyUnusedMethod this method is used in twig templates
     */
    public static function metadataView(string $json): array
    {
        try {
            $metadata = new Metadata($json);
            $grouped = $metadata->getGroupedExtraFields();
        } catch (Exception $e) {
            return array(
                'groups' => array(),
                'other' => new Markup(self::displayMessage(Tools::eLabHtmlspecialchars($e->getMessage()), 'ko', false), 'UTF-8'),
            );
        }

        $groups = array();
        foreach ($grouped as $group) {
            if (empty($group['extra_fields'])) {
                continue;
            }

            $fields = array();
            foreach ($group['extra_fields'] as $field) {
                $type = $field[MetadataEnum::Type->value] ?? 'text';
                $rawValue = $field[MetadataEnum::Value->value] ?? '';
                $values = is_array($rawValue) ? array_values($rawValue) : array($rawValue);
                $valueLabels = $field['value_labels'] ?? array();
                $newTab = ($field['open_in_current_tab'] ?? false) === true ? '' : ' target="_blank" rel="noopener"';
                $entries = array();

                foreach ($values ?: array(null) as $index => $value) {
                    $label = $values === array() ? '' : ($valueLabels[$index] ?? '');
                    $formattedValue = $value !== null && ($type === 'checkbox' || trim((string) $value) !== '')
                        ? new Markup(self::formatMetadataValue($type, $value, $newTab), 'UTF-8')
                        : null;
                    $entries[] = array(
                        'label' => is_string($label) ? $label : '',
                        'value' => $formattedValue,
                    );
                }
                $fields[] = array(
                    'name' => $field['name'],
                    'description' => $field[MetadataEnum::Description->value] ?? '',
                    'unit' => $field['unit'] ?? '',
                    'entries' => $entries,
                );
            }
            $groups[] = array('name' => $group['name'], 'fields' => $fields);
        }

        return array('groups' => $groups, 'other' => new Markup($metadata->getAnyContent(), 'UTF-8'));
    }

    public static function jsonDecode(string $json): array
    {
        return json_decode($json, true, 3, JSON_THROW_ON_ERROR);
    }

    public static function toSymbol(int $currency): string
    {
        return Currency::from($currency)->toSymbol();
    }

    public static function formatMfaSecret(string $input): string
    {
        return implode(' ', str_split($input, 4));
    }

    public static function array2String(array $input, ?int $depth = null): string
    {
        $str = '';
        foreach ($input as $key => $value) {
            $depth ??= 0;
            if (is_array($value)) {
                $value = self::array2String($value, $depth + 1);
            } else {
                $value = Tools::eLabHtmlspecialchars((string) $value);
            }
            $str .= '<details style="--depth: ' . $depth . '"><summary>' . $key . '</summary>' . $value . '</details>';
        }
        return $str;
    }

    public static function any2string(string|array|null $input): string
    {
        if (is_string($input)) {
            return Tools::eLabHtmlspecialchars($input);
        }
        if (is_array($input)) {
            return self::array2String($input);
        }
        return '';
    }

    private static function formatMetadataValue(string $metadataType, mixed $value, string $newTab): string
    {
        $value = (string) $value;

        if ($metadataType === 'checkbox') {
            $checked = $value === 'on' ? ' checked="checked"' : '';
            return '<input class="d-block" disabled type="checkbox"' . $checked . '>';
        }
        if ($metadataType === 'text') {
            return nl2br(Tools::eLabHtmlspecialchars($value));
        }
        if ($metadataType === 'url') {
            return sprintf(
                '<a href="%1$s"%2$s>%1$s</a>',
                Tools::eLabHtmlspecialchars($value),
                $newTab,
            );
        }
        if ($metadataType === 'email') {
            return sprintf(
                '<a href="mailto:%1$s">%1$s</a>',
                Tools::eLabHtmlspecialchars($value),
            );
        }
        if (in_array($metadataType, array(EntityType::Experiments->value, EntityType::Items->value), true)) {
            $id = (int) $value;
            $page = $metadataType === EntityType::Items->value ? EntityType::Items->toPage() : EntityType::Experiments->toPage();
            return sprintf(
                '<a href="/%s?mode=view&amp;id=%d"%s><span %s data-id="%d" data-endpoint="%s">%s</span></a>',
                $page,
                $id,
                $newTab,
                $id !== 0 ? 'data-replace-with-title="true"' : '',
                $id,
                $metadataType,
                Tools::eLabHtmlspecialchars($value),
            );
        }
        if ($metadataType === 'users' && $value !== '') {
            try {
                $linkedUser = new Users((int) $value);
                $displayName = trim((string) ($linkedUser->userData['fullname'] ?? ''));
                if ($displayName === '') {
                    $displayName = (string) ($linkedUser->userData['email'] ?? $linkedUser->userData['userid'] ?? $value);
                }

                return Tools::eLabHtmlspecialchars($displayName);
            } catch (ResourceNotFoundException) {
                return _('User could not be found.');
            }
        }
        if ($metadataType === ApiEndpoint::Compounds->value && $value !== '') {
            $id = (int) $value;
            return sprintf(
                '<span %s data-id="%d" data-endpoint="%s">%s</span>',
                $id !== 0 ? 'data-replace-with-title="true"' : '',
                $id,
                ApiEndpoint::Compounds->value,
                Tools::eLabHtmlspecialchars($value),
            );
        }

        return Tools::eLabHtmlspecialchars($value);
    }
}
