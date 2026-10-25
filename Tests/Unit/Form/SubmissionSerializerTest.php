<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Tests\Unit\Form;

use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;
use Webconsulting\WebconTemplates\Form\Finisher\StoreSubmissionFinisher;
use Webconsulting\WebconTemplates\Form\Model\SubmittedField;
use Webconsulting\WebconTemplates\Form\SubmissionSerializer;

final class SubmissionSerializerTest extends TestCase
{
    #[Test]
    public function keepsEveryFieldLabelledAndInFormOrder(): void
    {
        $submission = (new SubmissionSerializer())->serialize([
            new SubmittedField('name', 'Your name', 'Text', 'Test Person', [], 'name'),
            new SubmittedField('email', 'Email', 'Email', 'test@example.com', [], 'email'),
            new SubmittedField('phone', 'Phone (optional)', 'Telephone', null, [], 'tel'),
            new SubmittedField('topic', 'What would you like to talk about?', 'RadioButton', 'Hygiene visit', ['Consultation' => 'Consultation', 'Hygiene visit' => 'Hygiene visit']),
            new SubmittedField('message', 'Anything we should know?', 'Textarea', "Two lines\nof text"),
        ]);

        self::assertSame([
            ['identifier' => 'name', 'label' => 'Your name', 'type' => 'Text', 'value' => 'Test Person'],
            ['identifier' => 'email', 'label' => 'Email', 'type' => 'Email', 'value' => 'test@example.com'],
            ['identifier' => 'phone', 'label' => 'Phone (optional)', 'type' => 'Telephone', 'value' => ''],
            ['identifier' => 'topic', 'label' => 'What would you like to talk about?', 'type' => 'RadioButton', 'value' => 'Hygiene visit', 'display' => 'Hygiene visit'],
            ['identifier' => 'message', 'label' => 'Anything we should know?', 'type' => 'Textarea', 'value' => "Two lines\nof text"],
        ], $submission->values);
        self::assertSame('Test Person', $submission->name);
        self::assertSame('test@example.com', $submission->email);
    }

    #[Test]
    public function choicesKeepTheSentKeyAndTheLabelTheVisitorSaw(): void
    {
        $submission = (new SubmissionSerializer())->serialize([
            new SubmittedField('class', 'Class', 'SingleSelect', 'yin-restore', ['yin-restore' => 'Yin & Restore', 'vinyasa' => 'Vinyasa Flow']),
            new SubmittedField('extras', 'Extras', 'MultiCheckbox', ['mat', 'towel'], ['mat' => 'A mat', 'towel' => 'A towel']),
            new SubmittedField('unknown', 'Unknown', 'SingleSelect', 'gone', ['kept' => 'Kept']),
            new SubmittedField('empty', 'Empty choice', 'SingleSelect', '', ['kept' => 'Kept']),
        ]);

        self::assertSame('yin-restore', $submission->values[0]['value']);
        self::assertSame('Yin & Restore', $submission->values[0]['display'] ?? null);
        self::assertSame(['mat', 'towel'], $submission->values[1]['value']);
        self::assertSame(['A mat', 'A towel'], $submission->values[1]['display'] ?? null);
        self::assertSame('gone', $submission->values[2]['display'] ?? null);
        self::assertSame('', $submission->values[3]['display'] ?? null);
    }

    #[Test]
    public function normalisesValuesToText(): void
    {
        self::assertSame('', SubmissionSerializer::normalise(null));
        self::assertSame('', SubmissionSerializer::normalise(false));
        self::assertSame('1', SubmissionSerializer::normalise(true));
        self::assertSame('3', SubmissionSerializer::normalise(3));
        self::assertSame('2.5', SubmissionSerializer::normalise(2.5));
        self::assertSame('2', SubmissionSerializer::normalise(2.0));
        self::assertSame('2026-11-07T10:00:00+01:00', SubmissionSerializer::normalise(new \DateTimeImmutable('2026-11-07 10:00:00', new \DateTimeZone('Europe/Vienna'))));
        self::assertSame(['a', 'b, c'], SubmissionSerializer::normalise(['a', ['b', 'c']]));
        self::assertSame('', SubmissionSerializer::normalise(new \stdClass()));
    }

    #[Test]
    public function findsTheNameFromAutocompleteTokensFirst(): void
    {
        $serializer = new SubmissionSerializer();

        $parley = $serializer->serialize([
            new SubmittedField('first-name', 'First name', 'Text', 'Test', [], 'given-name'),
            new SubmittedField('work-email', 'Work email', 'Email', 'test@example.com', [], 'email'),
            new SubmittedField('company', 'Company', 'Text', 'Example Ltd', [], 'organization'),
        ]);
        self::assertSame('Test', $parley->name);
        self::assertSame('test@example.com', $parley->email);

        $split = $serializer->serialize([
            new SubmittedField('given', 'Given name', 'Text', 'Test', [], 'given-name'),
            new SubmittedField('family', 'Family name', 'Text', 'Person', [], 'family-name'),
        ]);
        self::assertSame('Test Person', $split->name);

        $byIdentifier = $serializer->serialize([
            new SubmittedField('first-name', 'First name', 'Text', 'Test'),
            new SubmittedField('last-name', 'Last name', 'Text', 'Person'),
            new SubmittedField('contact-email', 'Contact', 'Text', 'person@example.com'),
        ]);
        self::assertSame('Test Person', $byIdentifier->name);
        self::assertSame('person@example.com', $byIdentifier->email);
    }

    #[Test]
    public function aNewsletterHasAnEmailAndNoName(): void
    {
        $submission = (new SubmissionSerializer())->serialize([
            new SubmittedField('email', 'Email address', 'Email', ' test@example.com ', [], 'email'),
        ]);

        self::assertSame('', $submission->name);
        self::assertSame('test@example.com', $submission->email);
    }

    #[Test]
    public function longValuesAreCutToTheColumnLength(): void
    {
        $submission = (new SubmissionSerializer())->serialize([
            new SubmittedField('name', 'Name', 'Text', str_repeat('ä', 300), [], 'name'),
        ]);

        self::assertSame(255, mb_strlen($submission->name));
        $value = $submission->values[0]['value'];
        self::assertIsString($value);
        self::assertSame(300, mb_strlen($value));
    }

    #[Test]
    public function encodesUnicodeAndSlashesReadably(): void
    {
        $submission = (new SubmissionSerializer())->serialize([
            new SubmittedField('message', 'Nachricht', 'Textarea', 'Grüße, 1/2 Tag'),
        ]);

        self::assertSame('[{"identifier":"message","label":"Nachricht","type":"Textarea","value":"Grüße, 1/2 Tag"}]', $submission->json());
    }

    #[Test]
    public function theDefinitionIdentifierLosesTheContentElementSuffix(): void
    {
        self::assertSame('oderaBooking', StoreSubmissionFinisher::definitionIdentifier('oderaBooking-161455', '161455'));
        self::assertSame('oderaBooking-2', StoreSubmissionFinisher::definitionIdentifier('oderaBooking-2', '161455'));
        self::assertSame('oderaBooking', StoreSubmissionFinisher::definitionIdentifier('oderaBooking', ''));
        self::assertSame('-161455', StoreSubmissionFinisher::definitionIdentifier('-161455', '161455'));
    }
}
