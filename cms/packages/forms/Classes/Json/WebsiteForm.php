<?php

declare(strict_types=1);

namespace Starter\Forms\Json;

use FriendsOfTYPO3\Headless\Form\Decorator\RichTextFormDefinitionDecorator;
use FriendsOfTYPO3\Headless\Form\Service\FormTranslationService;
use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3\CMS\Extbase\Utility\LocalizationUtility;

/**
 * What the website needs of a form. EXT:headless would output its whole definition, errors without the order of the
 * fields, and a failed mail as success. The component is T3CeFormFormframework.vue.
 */
final class WebsiteForm extends RichTextFormDefinitionDecorator
{
    private const string TEXTS = 'EXT:starter_forms/Resources/Private/Language/forms.xlf';
    /** Attributes of HTML administrators can set in the form editor */
    private const array ATTRIBUTES = ['autocomplete', 'max', 'maxlength', 'min', 'minlength', 'pattern', 'placeholder', 'step'];

    /** @var array<string, array{name: string, value: string}> by identifier */
    private array $hidden = [];
    private string $honeypot = '';
    /** @var array<string, string> names by identifier, in the order of the form */
    private array $names = [];

    /**
     * @param array<string, mixed> $definition
     * @return array<string, mixed>
     */
    public function __invoke(array $definition, int $currentPage): array
    {
        $this->formId = $definition['identifier'];
        ['message' => $message, 'failure' => $failure] = $this->readResult();
        // Nothing is left to fill in after sending.
        $fields = $message === '' ? $this->createFields($definition['renderables'][$currentPage]['renderables'] ?? []) : [];
        return [
            'id' => $this->formId,
            'submit' => $message === '' ? $this->translateSubmitButton($definition['renderingOptions'] ?? []) : '',
            'fields' => $fields,
            // Tokens and state are new in every answer.
            'hidden' => array_values($this->hidden),
            // Name of a field only robots fill in
            'honeypot' => $this->honeypot,
            'errors' => $this->createErrors(),
            'failure' => $failure,
            'message' => $message,
        ];
    }

    /**
     * EXT:headless translates everything but this.
     *
     * @param array<string, mixed> $renderingOptions
     */
    private function translateSubmitButton(array $renderingOptions): string
    {
        $form = ['identifier' => $this->formId, 'type' => 'Page', 'renderingOptions' => ['submitButtonLabel' => $renderingOptions['submitButtonLabel'] ?? '']];
        $renderingOptions['translation']['translationFiles'][] = self::TEXTS;
        $label = GeneralUtility::makeInstance(FormTranslationService::class)
            ->translateElementValue($form, ['submitButtonLabel'], ['identifier' => $this->formId, 'renderingOptions' => $renderingOptions]);
        return is_string($label) ? $label : '';
    }

    /**
     * @param array<int, array<string, mixed>> $elements
     * @return list<array<string, mixed>>
     */
    private function createFields(array $elements): array
    {
        $fields = [];
        foreach ($elements as $element) {
            if (!($element['renderingOptions']['enabled'] ?? true)) {
                continue;
            }
            $name = sprintf('tx_form_formframework[%s][%s]', $this->formId, $element['identifier']);
            if ($element['type'] === 'Honeypot') {
                $this->honeypot = $name;
            } elseif ($element['type'] === 'Hidden') {
                $this->hidden[$element['identifier']] = ['name' => $name, 'value' => (string)($element['defaultValue'] ?? '')];
            } else {
                $this->names[$element['identifier']] = $name;
                $fields[] = $this->createField($name, $element);
            }
        }
        return $fields;
    }

    /**
     * @param array<string, mixed> $element
     * @return array<string, mixed>
     */
    private function createField(string $name, array $element): array
    {
        $properties = $element['properties'] ?? [];
        $attributes = $properties['fluidAdditionalAttributes'] ?? [];
        // Only these two may contain formatted text, such as the link to the privacy policy.
        $html = match ($element['type']) {
            'Checkbox' => (string)($element['label'] ?? ''),
            'StaticText' => (string)($properties['text'] ?? ''),
            default => '',
        };
        $options = [];
        if (($properties['prependOptionLabel'] ?? '') !== '') {
            $options[] = ['value' => '', 'label' => (string)$properties['prependOptionLabel']];
        }
        foreach ($properties['options'] ?? [] as $value => $label) {
            $options[] = ['value' => (string)$value, 'label' => (string)$label];
        }
        $isFormatted = $element['type'] === 'StaticText' || str_contains($html, '<');
        return [
            // A text or a group is nothing the browser sends.
            'name' => in_array($element['type'], ['StaticText', 'Fieldset'], true) ? '' : $name,
            'type' => $element['type'],
            'label' => trim(strip_tags((string)($element['label'] ?? ''))),
            // A paragraph is not allowed inside of a label.
            'html' => $html !== '' && $isFormatted ? str_replace($element['type'] === 'Checkbox' ? ['<p>', '</p>'] : [], '', $this->processRichText($html)) : '',
            'description' => (string)($properties['elementDescription'] ?? ''),
            'required' => in_array('NotEmpty', array_column($element['validators'] ?? [], 'identifier'), true),
            'value' => array_values(array_filter(array_map(strval(...), (array)($element['defaultValue'] ?? [])), static fn(string $value): bool => $value !== '')),
            'options' => $options,
            'attributes' => array_map(strval(...), array_filter(array_intersect_key($attributes, array_flip(self::ATTRIBUTES)), static fn(mixed $value): bool => (string)$value !== '')) ?: null,
            'fields' => $this->createFields($element['renderables'] ?? []),
        ];
    }

    /**
     * @return list<array{name: string, text: string}> without a name if the error belongs to no field visitors see
     */
    private function createErrors(): array
    {
        $texts = $this->formStatus['errors'] ?? [];
        $errors = [];
        foreach (array_intersect_key($this->names, $texts) as $identifier => $name) {
            $errors[] = ['name' => $name, 'text' => (string)$texts[$identifier]];
        }
        foreach (array_diff_key($texts, $this->names) as $identifier => $text) {
            // The Core asks visitors not to fill a field they cannot see.
            $isHoneypot = !isset($this->hidden[$identifier]);
            $errors[] = ['name' => '', 'text' => $isHoneypot ? (string)LocalizationUtility::translate('LLL:' . self::TEXTS . ':form.honeypot.error') : (string)$text];
        }
        return $errors;
    }

    /**
     * The finishers of this package answer with JSON. EXT:headless decodes it, unless there are several answers.
     *
     * @return array{message: string, failure: string}
     */
    private function readResult(): array
    {
        if (($this->formStatus['status'] ?? null) !== 'success') {
            return ['message' => '', 'failure' => ''];
        }
        $answer = $this->formStatus['actionAfterSuccess'] ?? null;
        $message = (string)($answer->message ?? '');
        $failure = (string)($answer->failure ?? '');
        if ($message === '' && $failure === '') {
            // A form without a confirmation. Visitors would send it again.
            $message = (string)LocalizationUtility::translate('LLL:' . self::TEXTS . ':form.sent');
        }
        return ['message' => $message, 'failure' => $failure];
    }
}
