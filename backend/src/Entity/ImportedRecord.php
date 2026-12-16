<?php

declare(strict_types=1);

namespace App\Entity;

use Doctrine\ORM\Mapping as ORM;

/**
 * Remembers that an entry from another app's export has been imported for a baby, so importing a
 * later export of the same app adds only what is new.
 *
 * Kept apart from the entries on purpose: an imported entry deleted in Babylog stays deleted on the
 * next import instead of coming back.
 */
#[ORM\Entity]
#[ORM\UniqueConstraint(columns: ['baby_id', 'source', 'external_id'])]
class ImportedRecord
{
    #[ORM\Id]
    #[ORM\GeneratedValue]
    #[ORM\Column]
    private ?int $id = null;

    #[ORM\ManyToOne]
    #[ORM\JoinColumn(nullable: false, onDelete: 'CASCADE')]
    private Baby $baby;

    #[ORM\Column(length: 30)]
    private string $source;

    #[ORM\Column(length: 64)]
    private string $externalId;

    #[ORM\Column]
    private \DateTimeImmutable $importedAt;

    public function __construct(Baby $baby, string $source, string $externalId)
    {
        $this->baby = $baby;
        $this->source = $source;
        $this->externalId = $externalId;
        $this->importedAt = new \DateTimeImmutable();
    }
}
