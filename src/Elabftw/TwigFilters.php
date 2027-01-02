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

use function is_array;
use function implode;
use function hash;
use function str_split;
use function is_string;
use function json_decode;
use function sprintf;
use function nl2br;
use function preg_match;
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

        $attributes = '';
        $closeButton = '';
        if ($closable) {
            // Keep announcements hidden until JS checks the stored dismissal.
            $attributes = sprintf(" hidden data-dismiss-key='%s'", hash('xxh3', $message));
            $closeButton = sprintf(
                "<button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='%s'></button>",
                Tools::eLabHtmlspecialchars(_('Close')),
            );
        }

        // "status" role: see WCAG2.1 4.1.3
        return sprintf(
            "<div role='status'%s class='alert alert-%s%s'><i class='fa-fw fas %s color-%s'></i>%s %s</div>",
            $attributes,
            $level->toAlertClass(),
            $closable ? ' alert-dismissible' : '',
            $level->toFaIcon(),
            $level->toAlertClass(),
            $closeButton,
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
     * @param bool $printIris write the ontology IRIs as text instead of icons: in a pdf there is no icon font and no tooltip
     * @psalm-suppress PossiblyUnusedMethod this method is used in twig templates
     */
    public static function formatMetadata(string $json, bool $printIris = false): string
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
            $final .= sprintf("<div><h4 data-action='toggle-next' data-opened-icon='fa-caret-down' data-closed-icon='fa-caret-right' class='mt-4 d-inline togglable-section-title'><i class='fas fa-caret-down fa-fw me-2'></i>%s</h4>", Tools::eLabHtmlspecialchars($group['name']));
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

                // ontology annotations: displayed from the stored metadata, without querying the ontology service
                $valueIri = $field[OntologyMetadata::VALUE_IRI] ?? null;
                $fieldTerm = $field[OntologyMetadata::FIELD_TERM] ?? null;
                $fieldIcon = is_array($fieldTerm) ? self::ontologyMark($fieldTerm['iri'] ?? null, $printIris) : '';

                if (is_array($value)) {
                    $html = '';
                    $valueLabels = $field['value_labels'] ?? array();
                    foreach (array_values($value) as $index => $item) {
                        $label = '';
                        if (isset($valueLabels[$index]) && is_string($valueLabels[$index]) && $valueLabels[$index] !== '') {
                            $label = sprintf(
                                '<span class="badge rounded-pill text-bg-light">%s</span><br>',
                                Tools::eLabHtmlspecialchars($valueLabels[$index]),
                            );
                        }
                        $html .= sprintf(
                            '<p>%s%s%s%s</p>',
                            $label,
                            self::formatMetadataValue($metadataType, $item, $newTab),
                            $unit,
                            is_array($valueIri) ? self::ontologyMark($valueIri[$index] ?? null, $printIris) : '',
                        );
                    }
                    $value = $html;
                    // the unit was rendered once for each value above
                    $unit = '';
                } else {
                    $value = self::formatMetadataValue($metadataType, $value, $newTab);
                    $unit .= self::ontologyMark($valueIri, $printIris);
                }

                $final .= sprintf(
                    '<h5 class="mb-0">%s%s</h5>%s<h6>%s%s</h6>',
                    Tools::eLabHtmlspecialchars($field['name']),
                    $fieldIcon,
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

    private static function ontologyMark(mixed $iri, bool $printIris): string
    {
        if (!is_string($iri) || $iri === '') {
            return '';
        }
        if ($printIris) {
            return sprintf(' <span class="ontology-iri">(%s)</span>', Tools::eLabHtmlspecialchars($iri));
        }
        return sprintf('<i class="fas fa-diagram-project ms-1 smallgray" role="img" title="%1$s" aria-label="%1$s"></i>', Tools::eLabHtmlspecialchars(_('This term is linked to an ontology.') . "\n" . $iri));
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
            // same schemes as getSafeHref() in misc.ts: anything else (javascript:, data:...) could run code on click
            if (preg_match('/^(?:https?|ftp|mailto):/i', $value) !== 1) {
                return Tools::eLabHtmlspecialchars($value);
            }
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

                return $displayName;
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
