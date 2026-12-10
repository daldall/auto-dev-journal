# Validasi dan Transformasi Otomatis dengan Property Hooks PHP 8.4

- **Kategori:** PHP 8.4
- **Tanggal:** 10 Dec 2026 09:39 WIB

## Penjelasan

Property hooks memungkinkan logika get dan set ditulis langsung pada properti class tanpa boilerplate getter/setter tradisional.

## Contoh Kode

```php
<?php

declare(strict_types=1);

class UserProfile
{
    public string $email {
        set (string $value) {
            if (! filter_var($value, FILTER_VALIDATE_EMAIL)) {
                throw new InvalidArgumentException('Format email tidak valid.');
            }
            $this->email = strtolower(trim($value));
        }
    }

    public function __construct(string $email)
    {
        $this->email = $email;
    }
}
```
