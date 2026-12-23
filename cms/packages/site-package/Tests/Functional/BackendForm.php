<?php

declare(strict_types=1);

namespace Starter\SitePackage\Tests\Functional;

use Dom\Element;
use Dom\HTMLDocument;
use TYPO3\CMS\Backend\Form\FormDataCompiler;
use TYPO3\CMS\Backend\Form\FormDataGroup\TcaDatabaseRecord;
use TYPO3\CMS\Backend\Form\NodeFactory;
use TYPO3\CMS\Core\Http\ServerRequest;

/**
 * The form of a record as EXT:backend renders it for the current user, and what a browser would send.
 */
final readonly class BackendForm
{
    /**
     * @param array<string, mixed> $columns TCA of the columns, with the items this user can choose here
     * @param array<string, mixed> $values what the browser sends without any input
     */
    private function __construct(
        public int|string $uid,
        public string $type,
        public array $columns,
        public array $values,
    ) {}

    /**
     * @param int $uid of the record, or of its page if it is new
     * @param array<string, int|string> $defaults what the wizard for new records passes to the form
     */
    public static function open(FormDataCompiler $compiler, TcaDatabaseRecord $group, NodeFactory $nodeFactory, ServerRequest $request, string $table, int $uid, ?array $defaults = null): self
    {
        $form = $compiler->compile([
            'request' => $request,
            'tableName' => $table,
            'vanillaUid' => $uid,
            'command' => $defaults === null ? 'edit' : 'new',
            'defaultValues' => [$table => $defaults ?? []],
        ], $group);
        $html = $nodeFactory->create(['renderType' => 'formWrapContainer'] + $form)->render()['html'];
        $id = $form['databaseRow']['uid'];
        // The controller adds the page of new records to the form.
        $values = (self::read($html)[$table][$id] ?? []) + ($defaults === null ? [] : ['pid' => $uid]);
        return new self($id, (string)$form['recordTypeValue'], $form['processedTca']['columns'], $values);
    }

    /**
     * @return array<string, array<int|string, array<string, mixed>>>
     */
    private static function read(string $html): array
    {
        $pairs = [];
        foreach (HTMLDocument::createFromString('<!DOCTYPE html>' . $html, LIBXML_NOERROR)->querySelectorAll('input, select, textarea') as $field) {
            $name = (string)$field->getAttribute('name');
            $isUnchecked = in_array($field->getAttribute('type'), ['checkbox', 'radio'], true) && !$field->hasAttribute('checked');
            if (!str_starts_with($name, 'data[') || $isUnchecked || $field->hasAttribute('disabled')) {
                continue;
            }
            foreach (self::readValues($field) as $value) {
                $pairs[] = rawurlencode($name) . '=' . rawurlencode($value);
            }
        }
        parse_str(implode('&', $pairs), $data);
        /** @var array<string, array<int|string, array<string, mixed>>> $records */
        $records = $data['data'] ?? [];
        return $records;
    }

    /**
     * @return list<string>
     */
    private static function readValues(Element $field): array
    {
        if ($field->localName !== 'select') {
            return [$field->localName === 'textarea' ? (string)$field->textContent : (string)$field->getAttribute('value')];
        }
        $options = iterator_to_array($field->querySelectorAll('option[selected]'));
        if ($options === [] && !$field->hasAttribute('multiple')) {
            // This is how a wrong list of items destroys a record: the browser sends the first one.
            $options = array_filter([$field->querySelector('option')]);
        }
        return array_values(array_map(static fn(Element $option): string => $option->getAttribute('value') ?? (string)$option->textContent, $options));
    }
}
