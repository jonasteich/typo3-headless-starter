<?php

declare(strict_types=1);

namespace Starter\Forms\Setup;

use Starter\SitePackage\Setup\ExampleContent;
use Starter\SitePackage\Setup\ExampleParent;
use Starter\SitePackage\Setup\RecordWriter;
use TYPO3\CMS\Core\Utility\StringUtility;
use TYPO3\CMS\Form\Domain\Repository\FormDefinitionRepository;
use TYPO3\CMS\Form\Mvc\Persistence\FormPersistenceManagerInterface;

/**
 * The contact page, and a page with every field the form editor offers. Its form is in the database, like all forms
 * that are built in the backend.
 */
final readonly class ExampleForms implements ExampleContent
{
    public const string RECIPIENT = 'redaktion@example.com';
    private const int ENGLISH = 1;
    private const string SLUG = '/kontakt';
    private const string CONTACT_FORM = 'EXT:starter_forms/Resources/Private/Forms/contact.form.yaml';
    private const string ALL_FIELDS = 'all-fields';

    public function __construct(
        private ExampleParent $parent,
        private RecordWriter $writer,
        private FormPersistenceManagerInterface $forms,
        private FormDefinitionRepository $savedForms,
    ) {}

    public function create(): bool
    {
        $rootPageId = $this->parent->findForNewPage(self::SLUG);
        if ($rootPageId === null) {
            return false;
        }
        $uids = $this->writer->write([
            'pages' => [
                'NEWfields' => ['pid' => $rootPageId, 'title' => 'Formularfelder', 'slug' => '/formularfelder', 'hidden' => 0, 'nav_hide' => 1],
                'NEWcontact' => ['pid' => '-NEWfields', 'title' => 'Kontakt', 'slug' => self::SLUG, 'hidden' => 0],
            ],
            'tt_content' => [
                'NEWfieldsForm' => $this->createElement('NEWfields', 'Alle Felder', $this->saveFormWithAllFields($rootPageId), self::ALL_FIELDS),
                'NEWcontactForm' => $this->createElement('NEWcontact', 'Schreiben Sie uns', self::CONTACT_FORM, 'contact'),
            ],
        ]);
        $this->writer->write(['pages' => ['NEWtranslation' => [
            'pid' => $rootPageId,
            'l10n_parent' => $uids['NEWcontact'],
            'sys_language_uid' => self::ENGLISH,
            'title' => 'Contact',
            'slug' => '/contact',
            'hidden' => 0,
        ]]]);
        $translation = $this->writer->localize('tt_content', $uids['NEWcontactForm'], self::ENGLISH);
        $this->writer->write(['tt_content' => [$translation => ['header' => 'Write to us', 'hidden' => 0]]]);
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    private function createElement(string $page, string $header, string $form, string $formIdentifier): array
    {
        $recipient = ['_arrayContainer' => ['el' => ['email' => ['vDEF' => self::RECIPIENT], 'name' => ['vDEF' => 'Redaktion']]]];
        // The name EXT:form gives to the tab with the settings of a finisher
        $tab = md5($form . 'standard' . $formIdentifier . 'EmailToReceiver');
        return [
            'pid' => $page,
            'CType' => 'form_formframework',
            'header' => $header,
            'pi_flexform' => ['data' => [
                'sDEF' => ['lDEF' => ['settings.persistenceIdentifier' => ['vDEF' => $form], 'settings.overrideFinishers' => ['vDEF' => '1']]],
                $tab => ['lDEF' => ['settings.finishers.EmailToReceiver.recipients' => ['el' => ['recipient' => $recipient]]]],
            ]],
        ];
    }

    private function saveFormWithAllFields(int $rootPageId): string
    {
        $uid = $this->savedForms->findUidByFormIdentifier(self::ALL_FIELDS);
        return $this->forms->save($uid === null ? StringUtility::getUniqueId('NEW') : (string)$uid, $this->defineFormWithAllFields($rootPageId), [])->identifier;
    }

    /**
     * @return array<string, mixed> as the form editor saves it
     */
    private function defineFormWithAllFields(int $rootPageId): array
    {
        $required = ['properties' => ['fluidAdditionalAttributes' => ['required' => 'required']], 'validators' => [['identifier' => 'NotEmpty']]];
        $options = ['properties' => ['options' => ['a' => 'Auswahl A', 'b' => 'Auswahl B']]];
        $field = static fn(string $type, string $label, array $settings = []): array => ['type' => $type, 'identifier' => strtolower($type), 'label' => $label] + $settings;
        return [
            'identifier' => self::ALL_FIELDS,
            'label' => 'Example with every field',
            'type' => 'Form',
            'prototypeName' => 'standard',
            'renderingOptions' => ['submitButtonLabel' => 'Absenden'],
            'finishers' => [
                ['identifier' => 'EmailToReceiver', 'options' => [
                    'subject' => 'Alle Felder: {text}',
                    'recipients' => [],
                    'senderAddress' => '',
                    'replyToRecipients' => ['{email}' => '{text}'],
                    'addHtmlPart' => true,
                    'attachUploads' => false,
                    'title' => 'Alle Felder',
                ]],
                ['identifier' => 'Confirmation', 'options' => ['message' => sprintf('<p>Vielen Dank. <a href="t3://page?uid=%d">Zur Startseite</a></p>', $rootPageId), 'contentElementUid' => '']],
            ],
            'renderables' => [['type' => 'Page', 'identifier' => 'page-1', 'label' => '', 'renderables' => [
                $field('StaticText', 'Hinweis', ['properties' => ['text' => '<p>Ein Text <strong>zwischen</strong> den Feldern</p>']]),
                ['type' => 'Fieldset', 'identifier' => 'fieldset', 'label' => 'Eingaben', 'renderables' => [
                    $field('Text', 'Text', array_replace_recursive($required, ['properties' => ['fluidAdditionalAttributes' => ['placeholder' => 'Beispiel']]])),
                    $field('Textarea', 'Mehrzeiliger Text', ['defaultValue' => "Zeile eins\nZeile zwei"]),
                    $field('Email', 'E-Mail', array_replace_recursive($required, ['validators' => [['identifier' => 'NotEmpty'], ['identifier' => 'EmailAddress']]])),
                    $field('Telephone', 'Telefon'),
                    $field('Url', 'Internetadresse'),
                    $field('Number', 'Zahl', ['properties' => ['fluidAdditionalAttributes' => ['min' => '1', 'max' => '10', 'step' => '1']], 'validators' => [['identifier' => 'NumberRange', 'options' => ['minimum' => 1, 'maximum' => 10]]]]),
                    $field('Date', 'Datum', ['properties' => ['elementDescription' => 'Ihr Wunschtermin']]),
                ]],
                ['type' => 'Fieldset', 'identifier' => 'fieldset-2', 'label' => 'Auswahl', 'renderables' => [
                    $field('SingleSelect', 'Eins aus der Liste', array_replace_recursive($options, ['properties' => ['prependOptionLabel' => 'Bitte wählen']])),
                    $field('MultiSelect', 'Mehrere aus der Liste', $options),
                    $field('RadioButton', 'Eins davon', $options + ['defaultValue' => 'b']),
                    $field('MultiCheckbox', 'Mehrere davon', $options + ['defaultValue' => ['a']]),
                    $field('Checkbox', sprintf('Ich habe die <a href="t3://page?uid=%d">Hinweise</a> gelesen', $rootPageId), $required),
                ]],
                $field('Hidden', 'Verborgen', ['defaultValue' => 'unsichtbar']),
            ]]],
        ];
    }
}
