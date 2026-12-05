<?php
declare(strict_types=1);

namespace Fotoindeks\Domain;

/** Bærer en forhåndsvisnings resultat ud af en transaktion, så ændringerne rulles tilbage. */
final class PreviewDone extends \RuntimeException
{
    public function __construct(public readonly array $result)
    {
        parent::__construct('preview');
    }
}
