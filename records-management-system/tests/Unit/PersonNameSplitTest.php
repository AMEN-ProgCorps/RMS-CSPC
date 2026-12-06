<?php

namespace Tests\Unit;

use App\Helpers\RegisterPersistHelper;
use Tests\TestCase;

class PersonNameSplitTest extends TestCase
{
    public function test_splits_multiple_originators_separated_by_commas(): void
    {
        $this->assertSame(
            ['Ju-an C. Adoptante', 'Jane De Lion'],
            RegisterPersistHelper::splitPersonNames('Ju-an C. Adoptante, Jane De Lion')
        );

        $this->assertSame(
            ['Ju-an C. Adoptante', 'Jim Kenneth Bolalin'],
            RegisterPersistHelper::splitPersonNames('Ju-an C. Adoptante, Jim Kenneth Bolalin')
        );
    }

    public function test_preserves_generational_and_academic_extensions(): void
    {
        $this->assertSame(
            ['Ju-an C. Adoptante, Jr.', 'Jane De Lion'],
            RegisterPersistHelper::splitPersonNames('Ju-an C. Adoptante, Jr., Jane De Lion')
        );

        $this->assertSame(
            ['Juan Dela Cruz, III', 'Maria Santos, Ph.D., LPT'],
            RegisterPersistHelper::splitPersonNames('Juan Dela Cruz, III, Maria Santos, Ph.D., LPT')
        );

        $this->assertSame(
            ['Dr. Pedro Penduko, Sr., CPA, MBA, CESO IV'],
            RegisterPersistHelper::splitPersonNames('Dr. Pedro Penduko, Sr., CPA, MBA, CESO IV')
        );

        $this->assertSame(
            ['Engr. Jose Rizal, MIT', 'Maria Clara, EdD (Cand.)'],
            RegisterPersistHelper::splitPersonNames('Engr. Jose Rizal, MIT, Maria Clara, EdD (Cand.)')
        );
    }

    public function test_does_not_mistake_philippine_ma_first_name_for_ma_degree(): void
    {
        $this->assertSame(
            ['Ju-an C. Adoptante', 'Ma. Elena Santos'],
            RegisterPersistHelper::splitPersonNames('Ju-an C. Adoptante, Ma. Elena Santos')
        );

        $this->assertSame(
            ['Ju-an C. Adoptante, M.A.', 'Ma. Elena Santos, MAEd'],
            RegisterPersistHelper::splitPersonNames('Ju-an C. Adoptante, M.A., Ma. Elena Santos, MAEd')
        );
    }

    public function test_preserves_health_sciences_midwifery_and_nursing_extensions(): void
    {
        $this->assertSame(
            ['Maria Santos, RM, MAN', 'Jane De Lion, RM, MAN, PHD'],
            RegisterPersistHelper::splitPersonNames('Maria Santos, RM, MAN, Jane De Lion, RM, MAN, PHD')
        );

        $this->assertSame(
            ['Elena Cruz, RM, RN'],
            RegisterPersistHelper::splitPersonNames('Elena Cruz, RM, RN')
        );

        $this->assertSame(
            ['Ana Reyes, MNE', 'Rosa Lim, MSPH'],
            RegisterPersistHelper::splitPersonNames('Ana Reyes, MNE, Rosa Lim, MSPH')
        );

        // Unknown future ALL-CAPS degree acronyms after a person name stay attached,
        // while standalone office codes like "ICTU, RFIU" still split.
        $this->assertSame(
            ['Maria Santos, XYZD'],
            RegisterPersistHelper::splitPersonNames('Maria Santos, XYZD')
        );
        $this->assertSame(
            ['ICTU', 'RFIU'],
            RegisterPersistHelper::splitPersonNames('ICTU, RFIU')
        );

        $this->assertTrue(RegisterPersistHelper::isExtensionOnlyName('RM, MAN'));
        $this->assertTrue(RegisterPersistHelper::isExtensionOnlyName('RM, MAN, PHD'));
        $this->assertTrue(RegisterPersistHelper::isExtensionOnlyName('RM, RN'));
        $this->assertTrue(RegisterPersistHelper::isExtensionOnlyName('MNE'));
        $this->assertTrue(RegisterPersistHelper::isExtensionOnlyName('MSPH'));
        $this->assertFalse(RegisterPersistHelper::isExtensionOnlyName('Maria Santos, RM, MAN'));
    }

    public function test_deduplicates_case_insensitively_and_normalizes_whitespace(): void
    {
        $this->assertSame(
            ['Ju-an C. Adoptante', 'Jane De Lion'],
            RegisterPersistHelper::splitPersonNames([
                'Ju-an C. Adoptante, Jane De Lion',
                '  ju-an   c. adoptante , JANE DE LION ',
            ])
        );
    }
}
