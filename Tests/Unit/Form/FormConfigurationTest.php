<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Form\EventListener\ConfigureTemplateFormEmail;
use Webconsulting\WebconTemplates\Form\EventListener\TemplateFormGuard;
use Webconsulting\WebconTemplates\Form\Model\CleanupResult;
use Webconsulting\WebconTemplates\Form\Model\RetentionPeriod;
use Webconsulting\WebconTemplates\Form\Model\StoragePidList;
use Webconsulting\WebconTemplates\Seeding\FormDefinitionSeeder;

/**
 * The pure parts around the template forms: the e-mail placeholders, the
 * form guard's decision, the seeder's checks and editor-change hash.
 */
final class FormConfigurationTest extends TestCase
{
    private const array NO_SETTINGS = ['receiverAddress' => '', 'receiverName' => '', 'senderAddress' => '', 'senderName' => '', 'systemSender' => ''];

    #[Test]
    public function placeholdersStayWithoutSettings(): void
    {
        $options = ['recipients' => ['forms@example.com' => 'Odera (demo studio)'], 'senderAddress' => 'no-reply@example.com', 'senderName' => 'Odera website'];

        self::assertSame($options, ConfigureTemplateFormEmail::configure($options, self::NO_SETTINGS));
    }

    #[Test]
    public function siteSettingsReplaceOnlyPlaceholders(): void
    {
        $settings = ['receiverAddress' => 'inbox@example.org', 'receiverName' => 'Inbox', 'senderAddress' => '', 'senderName' => 'Lab forms', 'systemSender' => 'system@example.org'];

        $placeholder = ConfigureTemplateFormEmail::configure(['recipients' => ['forms@example.com' => 'Odera'], 'senderAddress' => 'no-reply@example.com'], $settings);
        self::assertSame(['inbox@example.org' => 'Inbox'], $placeholder['recipients']);
        self::assertSame('system@example.org', $placeholder['senderAddress']);
        self::assertSame('Lab forms', $placeholder['senderName']);

        $editorChoice = ConfigureTemplateFormEmail::configure(['recipients' => ['studio@example.net' => 'Studio'], 'senderAddress' => 'web@example.net'], $settings);
        self::assertSame(['studio@example.net' => 'Studio'], $editorChoice['recipients']);
        self::assertSame('web@example.net', $editorChoice['senderAddress']);
    }

    #[Test]
    public function theGuardOffersEachSiteItsOwnDefinitions(): void
    {
        // form_definition uid => pid: 11 and 12 in Odera's folder, 21 in Ombra's, 30 at the root level.
        $pids = [11 => 7920, 12 => 7920, 21 => 7921, 30 => 0];

        // Odera's site (folder 7920)
        self::assertTrue(TemplateFormGuard::offers('', '', 7920, $pids));
        self::assertTrue(TemplateFormGuard::offers('11', '', 7920, $pids));
        self::assertFalse(TemplateFormGuard::offers('21', '', 7920, $pids));
        self::assertFalse(TemplateFormGuard::offers('30', '', 7920, $pids));
        self::assertFalse(TemplateFormGuard::offers('EXT:desiderio/Resources/Private/Forms/DesiderioContact.form.yaml', '', 7920, $pids));
        self::assertTrue(TemplateFormGuard::offers('21', '21', 7920, $pids), 'the current selection stays');

        // Any other site
        self::assertFalse(TemplateFormGuard::offers('11', '', 0, $pids));
        self::assertTrue(TemplateFormGuard::offers('30', '', 0, $pids));
        self::assertTrue(TemplateFormGuard::offers('EXT:desiderio/Resources/Private/Forms/DesiderioContact.form.yaml', '', 0, $pids));
        self::assertFalse(TemplateFormGuard::offers('EXT:webcon_templates/Resources/Private/Forms/Odera/booking.form.yaml', '', 0, $pids));
        self::assertTrue(TemplateFormGuard::offers('99', '', 0, $pids), 'an unknown uid is not a template definition');
    }

    #[Test]
    public function aSeedableDefinitionStoresIntoItsTemplatesFolder(): void
    {
        $definition = [
            'identifier' => 'oderaBooking',
            'label' => 'Odera: request a visit',
            'type' => 'Form',
            'finishers' => [
                ['identifier' => 'StoreSubmission', 'options' => ['storagePid' => 7920]],
                ['identifier' => 'Confirmation', 'options' => []],
            ],
        ];
        self::assertSame([], FormDefinitionSeeder::problems($definition, 7920));
        self::assertCount(1, FormDefinitionSeeder::problems($definition, 7921));

        $definition['finishers'] = [['identifier' => 'Confirmation']];
        self::assertCount(1, FormDefinitionSeeder::problems($definition, 7920));

        // identifier, type, label and the StoreSubmission finisher
        self::assertCount(4, FormDefinitionSeeder::problems(['identifier' => '1st form', 'type' => 'Page'], 7920));
    }

    #[Test]
    public function theRecordHashIgnoresJsonObjectOrderAndWhitespace(): void
    {
        $row = ['pid' => 7920, 'label' => 'Odera', 'identifier' => 'oderaBooking', 'configuration' => '{"type":"Form","renderables":[{"identifier":"a"},{"identifier":"b"}],"label":"Odera"}'];
        $reordered = ['pid' => '7920', 'label' => 'Odera', 'identifier' => 'oderaBooking', 'configuration' => "{\n  \"label\": \"Odera\",\n  \"type\": \"Form\", \"renderables\": [{\"identifier\": \"a\"}, {\"identifier\": \"b\"}]\n}"];
        self::assertSame(FormDefinitionSeeder::recordHash($row), FormDefinitionSeeder::recordHash($reordered));

        $edited = $row;
        $edited['configuration'] = '{"type":"Form","renderables":[{"identifier":"b"},{"identifier":"a"}],"label":"Odera"}';
        self::assertNotSame(FormDefinitionSeeder::recordHash($row), FormDefinitionSeeder::recordHash($edited), 'reordered fields are an edit');

        $moved = $row;
        $moved['pid'] = 0;
        self::assertNotSame(FormDefinitionSeeder::recordHash($row), FormDefinitionSeeder::recordHash($moved), 'a moved record is an edit');
    }

    #[Test]
    public function theCleanupSummaryCountsWhatWasDue(): void
    {
        $period = RetentionPeriod::default();
        $now = new \DateTimeImmutable('2026-10-25 03:30:00', new \DateTimeZone('UTC'));
        $result = new CleanupResult(StoragePidList::fromString('7920,7921'), $period, $period->cutoff($now), 4, 1, 0, true);

        self::assertSame(5, $result->due());
        self::assertSame('Dry run: would delete 5 form submission(s) from folder(s) 7920, 7921: 4 older than 3 months (before 2026-07-25 03:30 UTC), 1 deleted by an editor.', $result->summary());
    }
}
