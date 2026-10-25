<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use TYPO3\CMS\Core\Site\Entity\Site;
use TYPO3\CMS\Core\Site\Entity\SiteSettings;
use Webconsulting\WebconTemplates\Form\EventListener\ConfigureTemplateFormEmail;
use Webconsulting\WebconTemplates\Form\Model\ReceiverAddress;

/**
 * The decision ReceiverEmailFinisher makes before EmailToReceiver runs on a
 * template site: apply the site's webconTemplates.forms.* settings to the
 * finisher options (ConfigureTemplateFormEmail::configure), then mail only when
 * a recipient reaches a person (ReceiverAddress). Empty receiver setting and
 * the shipped placeholder = no mail; the stored submission is the copy.
 */
final class ReceiverDecisionTest extends TestCase
{
    private const array SHIPPED = [
        'subject' => 'Fernlow: intro call request from {name}',
        'recipients' => ['forms@example.com' => 'Fernlow (demo practice)'],
        'senderAddress' => 'no-reply@example.com',
        'senderName' => 'Fernlow website',
        'replyToRecipients' => ['{email}' => '{name}'],
    ];

    /**
     * @return iterable<string, array{string, bool}>
     */
    public static function addresses(): iterable
    {
        yield 'a real inbox' => ['studio@webconsulting.at', true];
        yield 'a sub-domain inbox' => ['forms@lab.webconsulting.at', true];
        yield 'surrounding whitespace' => ['  studio@webconsulting.at ', true];
        yield 'the shipped placeholder' => ['forms@example.com', false];
        yield 'upper case placeholder' => ['Forms@EXAMPLE.COM', false];
        yield 'example.net' => ['inbox@example.net', false];
        yield 'example.org' => ['inbox@example.org', false];
        yield 'a sub-domain of example.com' => ['inbox@mail.example.com', false];
        yield 'not example.com, only similar' => ['inbox@myexample.com', true];
        yield '.test' => ['inbox@studio.test', false];
        yield '.example' => ['inbox@studio.example', false];
        yield '.invalid' => ['inbox@studio.invalid', false];
        yield '.localhost' => ['inbox@lab.localhost', false];
        yield 'no address' => ['', false];
        yield 'not an address' => ['studio at webconsulting.at', false];
        yield 'an unresolved placeholder' => ['{email}', false];
    }

    #[Test]
    #[DataProvider('addresses')]
    public function onlyAddressesThatReachAPersonAreDeliverable(string $address, bool $deliverable): void
    {
        self::assertSame($deliverable, ReceiverAddress::isDeliverable($address));
    }

    #[Test]
    public function anEmptyReceiverSettingSendsNothing(): void
    {
        self::assertFalse(self::sends(self::SHIPPED, self::settings()));
    }

    #[Test]
    public function aReceiverSettingSendsToIt(): void
    {
        $settings = self::settings(['receiverAddress' => 'forms@lab.webconsulting.at', 'receiverName' => 'Lab inbox']);

        self::assertSame(['forms@lab.webconsulting.at' => 'Lab inbox'], ConfigureTemplateFormEmail::configure(self::SHIPPED, $settings)['recipients']);
        self::assertTrue(self::sends(self::SHIPPED, $settings));
    }

    #[Test]
    public function aReceiverSettingOnAReservedDomainSendsNothing(): void
    {
        self::assertFalse(self::sends(self::SHIPPED, self::settings(['receiverAddress' => 'inbox@example.org'])));
    }

    #[Test]
    public function anAddressTypedInTheFormsModuleCountsWithoutTheSetting(): void
    {
        $options = ['recipients' => ['studio@webconsulting.at' => 'Studio']] + self::SHIPPED;

        self::assertTrue(self::sends($options, self::settings()));
    }

    #[Test]
    public function noRecipientsAtAllSendNothing(): void
    {
        $options = self::SHIPPED;
        unset($options['recipients']);

        self::assertFalse(self::sends($options, self::settings(['receiverAddress' => 'forms@lab.webconsulting.at'])), 'only the placeholder is replaced, nothing is invented');
    }

    #[Test]
    public function filterDropsReservedRecipientsAndKeepsPlaceholders(): void
    {
        $recipients = ['forms@example.com' => 'Demo', 'studio@webconsulting.at' => 'Studio', '{email}' => '{name}', 'x@studio.test' => 'Test'];

        self::assertSame(['studio@webconsulting.at' => 'Studio', '{email}' => '{name}'], ReceiverAddress::filter($recipients));
        self::assertSame([1 => ['studio@webconsulting.at', 'Studio']], ReceiverAddress::filter([['forms@example.com', 'Demo'], ['studio@webconsulting.at', 'Studio']]), 'the list form TypoScript overrides write');
        self::assertSame([], ReceiverAddress::filter(['forms@example.com' => 'Demo']));
    }

    #[Test]
    public function onlyTemplateSitesAreConfigured(): void
    {
        self::assertNull(ConfigureTemplateFormEmail::settingsFor(null));
        self::assertNull(ConfigureTemplateFormEmail::settingsFor(self::site([])), 'a site without webconTemplates.theme.slug keeps core behaviour');

        $settings = ConfigureTemplateFormEmail::settingsFor(self::site(['theme' => ['slug' => 'fernlow'], 'forms' => ['receiverAddress' => ' forms@lab.webconsulting.at ', 'senderName' => 'Fernlow website']]));
        self::assertNotNull($settings);
        self::assertSame('forms@lab.webconsulting.at', $settings['receiverAddress']);
        self::assertSame('', $settings['receiverName']);
        self::assertSame('Fernlow website', $settings['senderName']);
    }

    /**
     * What ReceiverEmailFinisher::isEnabled() decides for literal addresses
     * (it resolves {field} placeholders through core's getRecipients() first).
     *
     * @param array<string, mixed> $options
     * @param array{receiverAddress: string, receiverName: string, senderAddress: string, senderName: string, systemSender: string} $settings
     */
    private static function sends(array $options, array $settings): bool
    {
        $recipients = ConfigureTemplateFormEmail::configure($options, $settings)['recipients'] ?? [];

        return ReceiverAddress::anyDeliverable(array_map('strval', array_keys(is_array($recipients) ? $recipients : [])));
    }

    /**
     * @param array<string, string> $overrides
     * @return array{receiverAddress: string, receiverName: string, senderAddress: string, senderName: string, systemSender: string}
     */
    private static function settings(array $overrides = []): array
    {
        return [
            'receiverAddress' => $overrides['receiverAddress'] ?? '',
            'receiverName' => $overrides['receiverName'] ?? '',
            'senderAddress' => $overrides['senderAddress'] ?? '',
            'senderName' => $overrides['senderName'] ?? '',
            'systemSender' => $overrides['systemSender'] ?? '',
        ];
    }

    /**
     * @param array<string, mixed> $webconTemplates
     */
    private static function site(array $webconTemplates): Site
    {
        $tree = $webconTemplates === [] ? [] : ['webconTemplates' => $webconTemplates];

        return new Site('template-test', 1, ['base' => '/', 'settings' => $tree], SiteSettings::createFromSettingsTree($tree));
    }
}
