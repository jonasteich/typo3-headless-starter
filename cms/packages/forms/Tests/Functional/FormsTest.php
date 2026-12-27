<?php

declare(strict_types=1);

namespace Starter\Forms\Tests\Functional;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Psr\Http\Message\ResponseInterface;
use Starter\Forms\Setup\ExampleForms;
use Starter\SitePackage\Tests\Functional\SiteTestCase;
use TYPO3\CMS\Core\Authentication\CommandLineUserAuthentication;
use TYPO3\CMS\Core\Core\Bootstrap;
use TYPO3\CMS\Core\Core\SystemEnvironmentBuilder;
use TYPO3\CMS\Core\Http\ServerRequest;
use TYPO3\CMS\Extbase\Configuration\ConfigurationManagerInterface;
use TYPO3\CMS\Form\Domain\Configuration\ConfigurationService;
use TYPO3\CMS\Form\Mvc\Persistence\FormPersistenceManagerInterface;
use TYPO3\TestingFramework\Core\Functional\Framework\Frontend\InternalRequest;

/**
 * Sends the forms as the website does: with the names and tokens of the JSON before.
 */
final class FormsTest extends SiteTestCase
{
    private const string MAILS = '/tmp/starter-forms-test.mbox';
    private const array MESSAGE = ['name' => 'Ada Lovelace', 'email' => 'ada@example.org', 'message' => "Grüße & Fragen\nZeile zwei"];
    private const array ALL_FIELDS = ['text' => 'Hallo', 'email' => 'ada@example.org', 'checkbox' => '1', 'radiobutton' => 'a', 'multicheckbox' => ['a', 'b']];

    protected function setUp(): void
    {
        $this->configurationToUseInTestInstance['MAIL'] = [
            'transport' => 'mbox',
            'transport_mbox_file' => self::MAILS,
            'defaultMailFromAddress' => 'website@example.com',
            'defaultMailFromName' => 'Website',
        ];
        parent::setUp();
        file_put_contents(self::MAILS, '');
        $this->repairSavedForms();
    }

    #[Test]
    #[DataProvider('pages')]
    public function formIsWhatTheWebsiteExpects(string $path, string $fixture): void
    {
        $this->assertMatchesFixture($fixture, $this->withoutTokens($this->request($path)));
    }

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function pages(): iterable
    {
        yield 'contact form' => ['/kontakt', 'kontakt'];
        yield 'contact form in English' => ['/en/contact', 'en-contact'];
        yield 'every field' => ['/formularfelder', 'formularfelder'];
    }

    #[Test]
    public function messageReachesTheRecipient(): void
    {
        $response = $this->send('/kontakt', self::MESSAGE);

        $this->assertMatchesFixture('kontakt-sent', $this->withoutTokens($response));
        $mail = $this->readMails();
        self::assertStringContainsString('To: Redaktion <' . ExampleForms::RECIPIENT . '>', $mail);
        self::assertStringContainsString('From: Website <website@example.com>', $mail);
        self::assertStringContainsString('Reply-To: Ada Lovelace <ada@example.org>', $mail);
        self::assertStringContainsString('Subject: Nachricht von Ada Lovelace', $mail);
        self::assertStringContainsString("Nachricht: Grüße & Fragen\nZeile zwei", $mail);
        self::assertStringContainsString('Grüße &amp; Fragen<br', $mail);
        self::assertStringNotContainsString('cms.example.com', $mail, 'Nobody should see the address of TYPO3');
    }

    #[Test]
    public function recipientReadsGermanMailsFromTheEnglishForm(): void
    {
        $form = $this->readForm($this->send('/en/contact', self::MESSAGE));

        self::assertStringContainsString('Thank you for your message', $form['message']);
        self::assertStringContainsString('Subject: Nachricht von Ada Lovelace', $this->readMails());
        self::assertStringContainsString('Nachricht: Gr', $this->readMails());
    }

    #[Test]
    public function serverRejectsInvalidValues(): void
    {
        $response = $this->send('/kontakt', ['name' => '   ', 'email' => 'ada@example.', 'message' => str_repeat('a', 5001)]);

        $this->assertMatchesFixture('kontakt-rejected', $this->withoutTokens($response));
        self::assertSame('', $this->readMails());
    }

    #[Test]
    public function rejectedFormCanBeSentAgain(): void
    {
        $rejected = $this->send('/kontakt', ['name' => 'Ada']);

        $form = $this->readForm($this->send('/kontakt', self::MESSAGE, $rejected));

        self::assertNotSame('', $form['message']);
        self::assertStringContainsString('ada@example.org', $this->readMails());
    }

    #[Test]
    public function failedMailIsNotASuccessAndCanBeSentAgain(): void
    {
        $uid = $this->findUid('tt_content', ['header' => 'Schreiben Sie uns']);
        $settings = (string)$this->getConnectionPool()->getConnectionForTable('tt_content')->select(['pi_flexform'], 'tt_content', ['uid' => $uid])->fetchOne();
        // Without a recipient EXT:form cannot send anything.
        $this->write(['tt_content' => [$uid => ['pi_flexform' => str_replace(ExampleForms::RECIPIENT, '', $settings)]]]);
        $failed = $this->send('/kontakt', self::MESSAGE);
        $this->assertMatchesFixture('kontakt-failed', $this->withoutTokens($failed));
        self::assertSame('', $this->readMails());

        $this->write(['tt_content' => [$uid => ['pi_flexform' => $settings]]]);
        self::assertNotSame('', $this->readForm($this->send('/kontakt', self::MESSAGE, $failed))['message']);
        self::assertStringContainsString('ada@example.org', $this->readMails());
    }

    #[Test]
    public function robotsAreStopped(): void
    {
        $page = $this->request('/kontakt');
        $honeypot = $this->getHoneypotName($this->readForm($page));

        $form = $this->readForm($this->send('/kontakt', self::MESSAGE + [$honeypot => 'https://example.org'], $page));

        self::assertSame([['name' => '', 'text' => 'Unser Spamschutz hat das Formular angehalten. Bitte laden Sie die Seite neu und versuchen Sie es noch einmal.']], $form['errors']);
        self::assertSame('', $this->readMails());
    }

    /**
     * @param array<string, mixed> $values
     */
    #[Test]
    #[DataProvider('forgedValues')]
    public function onlyOfferedValuesAreAccepted(array $values, string $field): void
    {
        $form = $this->readForm($this->send('/formularfelder', $values + self::ALL_FIELDS));

        self::assertSame(['all-fields'], array_unique(array_map(static fn(array $error): string => (string)preg_replace('/^.*\[([a-z-]+)-\d+].*$/', '$1', $error['name']), $form['errors'])));
        self::assertStringEndsWith('[' . $field . ']', $form['errors'][0]['name']);
        self::assertSame('', $this->readMails());
    }

    /**
     * @return iterable<string, array{array<string, mixed>, string}>
     */
    public static function forgedValues(): iterable
    {
        yield 'selection' => [['singleselect' => 'forged'], 'singleselect'];
        yield 'several from a list' => [['multiselect' => ['a', 'forged']], 'multiselect'];
        yield 'radio button' => [['radiobutton' => 'forged'], 'radiobutton'];
        yield 'checkboxes' => [['multicheckbox' => ['forged']], 'multicheckbox'];
        yield 'checkbox' => [['checkbox' => 'forged'], 'checkbox'];
        yield 'list instead of a text' => [['text' => ['forged']], 'text'];
    }

    #[Test]
    public function formFromTheDatabaseSendsEveryField(): void
    {
        $form = $this->readForm($this->send('/formularfelder', ['number' => '7', 'date' => '2030-06-01', 'singleselect' => 'b'] + self::ALL_FIELDS));

        self::assertSame([], $form['errors']);
        self::assertStringContainsString('Vielen Dank. <a href="/">Zur Startseite</a>', $form['message']);
        $mail = $this->readMails();
        self::assertStringContainsString('Zahl: 7', $mail);
        self::assertStringContainsString('Datum: 01.06.2030', $mail);
        self::assertStringContainsString('Eins aus der Liste: Auswahl B', $mail);
        self::assertStringContainsString('Eins davon: Auswahl A', $mail);
    }

    #[Test]
    public function visitorsGetAnAnswerWithoutAConfirmation(): void
    {
        $this->changeForm(static fn(array $form): array => ['finishers' => [$form['finishers'][0]]] + $form);

        self::assertSame('Vielen Dank, Ihre Angaben wurden gesendet.', $this->readForm($this->send('/formularfelder', self::ALL_FIELDS))['message']);
    }

    #[Test]
    public function failedMailWinsOverAConfirmationBeforeIt(): void
    {
        $this->changeForm(static function (array $form): array {
            $form['finishers'][0]['options']['subject'] = '';
            $form['finishers'] = array_reverse($form['finishers']);
            return $form;
        });

        $form = $this->readForm($this->send('/formularfelder', self::ALL_FIELDS));

        self::assertSame('', $form['message']);
        self::assertStringStartsWith('Ihre Nachricht konnte nicht gesendet werden.', $form['failure']);
        self::assertNotSame([], $form['fields'], 'Visitors need them to try again');
    }

    #[Test]
    public function finisherCanHaveAnErrorMessageOfItsOwn(): void
    {
        $this->changeForm(static function (array $form): array {
            $form['finishers'][0]['options'] = ['subject' => '', 'errorMessage' => 'Bitte rufen Sie uns an.'] + $form['finishers'][0]['options'];
            return $form;
        });

        self::assertSame('Bitte rufen Sie uns an.', $this->readForm($this->send('/formularfelder', self::ALL_FIELDS))['failure']);
    }

    #[Test]
    public function contentElementCanBeTheConfirmation(): void
    {
        $uid = $this->findUid('tt_content', ['header' => 'Teaser mit allen Feldern']);
        $this->changeForm(static function (array $form) use ($uid): array {
            $form['finishers'][1]['options']['contentElementUid'] = (string)$uid;
            return $form;
        });

        $response = $this->send('/formularfelder', self::ALL_FIELDS);

        self::assertSame(['starter_teaser', ''], [$this->readForm($response)['element']['type'], $this->readForm($response)['message']]);
        $this->assertMatchesFixture('formularfelder-sent', $this->withoutTokens($response));
    }

    #[Test]
    public function redirectReachesTheWebsite(): void
    {
        $uid = $this->findUid('pages', ['slug' => '/beispiele']);
        $this->changeForm(static function (array $form) use ($uid): array {
            $form['finishers'][1] = ['identifier' => 'Redirect', 'options' => ['pageUid' => (string)$uid, 'additionalParameters' => '']];
            return $form;
        });

        $response = $this->send('/formularfelder', self::ALL_FIELDS);

        self::assertSame(['redirectUrl' => '/beispiele', 'statusCode' => 303], json_decode((string)$response->getBody(), true));
        self::assertStringContainsString('ada@example.org', $this->readMails());
    }

    #[Test]
    public function checkboxCanHaveAnyValue(): void
    {
        $this->changeForm(static function (array $form): array {
            $form['renderables'][0]['renderables'][2]['renderables'][4]['properties']['value'] = 'yes';
            return $form;
        });

        $checkbox = $this->readForm($this->request('/formularfelder'))['fields'][2]['fields'][4];
        self::assertSame(['Checkbox', 'yes'], [$checkbox['type'], $checkbox['options'][0]['value']]);
        self::assertSame([], $this->readForm($this->send('/formularfelder', ['checkbox' => 'yes'] + self::ALL_FIELDS))['errors']);
    }

    #[Test]
    public function elementWithoutAFormDoesNotCostThePage(): void
    {
        $this->write(['tt_content' => [$this->findUid('tt_content', ['header' => 'Schreiben Sie uns']) => ['pi_flexform' => '']]]);

        $element = $this->fetchJson('/kontakt')['content']['colPos0'][0];

        self::assertSame(['Schreiben Sie uns', ''], [$element['content']['header'], $element['content']['form']]);
    }

    /** The form editor would save it with the form. */
    #[Test]
    public function formEditorDoesNotSeeTheDecorator(): void
    {
        $this->changeForm(static function (array $form): array {
            self::assertSame('Absenden', $form['renderingOptions']['submitButtonLabel']);
            self::assertArrayNotHasKey('formDecorator', $form['renderingOptions']);
            return $form;
        });
    }

    #[Test]
    public function websiteKnowsWhichFieldsTheFormEditorOffers(): void
    {
        $this->get(ConfigurationManagerInterface::class)->setRequest((new ServerRequest())->withAttribute('applicationType', SystemEnvironmentBuilder::REQUESTTYPE_BE));
        $prototype = $this->get(ConfigurationService::class)->getPrototypeConfiguration('standard');
        $types = array_keys(array_filter($prototype['formElementsDefinition'], static fn(array $element): bool => isset($element['formEditor']['group'])));
        sort($types);

        $this->assertMatchesFixture('form-fields', $types);
        self::assertSame(
            ['', 'EmailToReceiver', 'Redirect', 'Confirmation'],
            array_column($prototype['formElementsDefinition']['Form']['formEditor']['editors'][900]['selectOptions'], 'value'),
        );
    }

    /**
     * @param array<string, mixed> $values by identifier of the field
     */
    private function send(string $path, array $values, ?ResponseInterface $page = null): ResponseInterface
    {
        $element = $this->readElement($page ?? $this->request($path));
        $form = $element['content']['form'];
        $data = array_column($form['hidden'], 'value', 'name') + [$form['honeypot'] => ''];
        foreach ($values as $identifier => $value) {
            $data[sprintf('tx_form_formframework[%s][%s]', $form['id'], $identifier)] = $value;
        }
        $request = (new InternalRequest(self::CMS . $element['content']['link']['href']))
            ->withMethod('POST')
            ->withHeader('Content-Type', 'application/x-www-form-urlencoded')
            ->withHeader('Accept', 'application/json');
        $request->getBody()->write(http_build_query($data));
        return $this->executeFrontendSubRequest($request);
    }

    /**
     * @return array<string, mixed>
     */
    private function readForm(ResponseInterface $response): array
    {
        return $this->readElement($response)['content']['form'];
    }

    /**
     * @return array<string, mixed>
     */
    private function readElement(ResponseInterface $response): array
    {
        self::assertSame(200, $response->getStatusCode());
        return json_decode((string)$response->getBody(), true, 512, JSON_THROW_ON_ERROR)['content']['colPos0'][0];
    }

    /**
     * @param array<string, mixed> $form
     */
    private function getHoneypotName(array $form): string
    {
        return trim((string)strrchr($form['honeypot'], '['), '[]');
    }

    /** They are new in every answer, and the uid in the name of the form changes with every new example. */
    private function withoutTokens(ResponseInterface $response): mixed
    {
        self::assertSame(200, $response->getStatusCode());
        self::assertStringNotContainsString('cms.example.com', (string)$response->getBody());
        $form = $this->readForm($response);
        $honeypot = $this->getHoneypotName($form);
        $json = preg_replace(['/cHash=\w+/', '/(contact|all-fields)-\d+/'], ['cHash=hash', '$1-1'], (string)$response->getBody());
        $page = json_decode($honeypot === '' ? (string)$json : str_replace($honeypot, 'honeypot', (string)$json), false, 512, JSON_THROW_ON_ERROR);
        foreach ($page->content->colPos0[0]->content->form->hidden as $field) {
            if (preg_match('/\[__(trustedProperties|state|session)]$/', $field->name)) {
                $field->value = 'token';
            }
        }
        $page->content->colPos0[0]->content->link->linkText = '';
        return $page;
    }

    /**
     * @param callable(array<string, mixed>): array<string, mixed> $change
     */
    private function changeForm(callable $change): void
    {
        // The Core checks permissions.
        Bootstrap::initializeBackendUser(CommandLineUserAuthentication::class);
        Bootstrap::initializeBackendAuthentication();
        $uid = (string)$this->findUid('form_definition', ['identifier' => 'all-fields']);
        $forms = $this->get(FormPersistenceManagerInterface::class);
        $forms->save($uid, $change($forms->load($uid)), []);
    }

    /** The snapshot of the testing framework encodes columns of the type JSON a second time. */
    private function repairSavedForms(): void
    {
        $connection = $this->getConnectionPool()->getConnectionForTable('form_definition');
        foreach ($connection->select(['uid', 'configuration'], 'form_definition')->fetchAllKeyValue() as $uid => $json) {
            $configuration = json_decode((string)$json, true, 512, JSON_THROW_ON_ERROR);
            if (is_string($configuration)) {
                $connection->update('form_definition', ['configuration' => json_decode($configuration, true, 512, JSON_THROW_ON_ERROR)], ['uid' => $uid]);
            }
        }
    }

    private function readMails(): string
    {
        return str_replace("\r\n", "\n", quoted_printable_decode((string)file_get_contents(self::MAILS)));
    }
}
