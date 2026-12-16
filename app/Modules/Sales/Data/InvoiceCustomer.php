<?php

declare(strict_types=1);

namespace App\Modules\Sales\Data;

/**
 * L'entreprise (ou la personne) au nom de qui la facture est faite : nom, IFU, adresse et e-mail
 * de sa comptabilité. Les champs sont nettoyés (espaces en trop) ; vides, ils valent null.
 */
final readonly class InvoiceCustomer
{
    public string $name;

    public ?string $taxId;

    public ?string $address;

    public ?string $email;

    public function __construct(string $name, ?string $taxId = null, ?string $address = null, ?string $email = null)
    {
        $this->name = self::clean($name) ?? '';
        $this->taxId = self::clean($taxId);
        $this->address = self::clean($address);
        $this->email = self::clean($email);
    }

    /**
     * @return array{name: string, taxId: string, address: string, email: string}
     */
    public function toArray(): array
    {
        return ['name' => $this->name, 'taxId' => $this->taxId ?? '', 'address' => $this->address ?? '', 'email' => $this->email ?? ''];
    }

    private static function clean(?string $value): ?string
    {
        $value = trim((string) preg_replace('/\s+/u', ' ', (string) $value));

        return $value === '' ? null : $value;
    }
}
