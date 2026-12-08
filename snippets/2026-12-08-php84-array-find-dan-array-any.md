# Menggunakan array_find() dan array_any() di PHP 8.4

- **Kategori:** PHP 8.4
- **Tanggal:** 08 Dec 2026 18:39 WIB

## Penjelasan

PHP 8.4 menambahkan fungsi bawaan array_find(), array_find_key(), array_any(), dan array_all() sehingga pencarian elemen array tidak lagi membutuhkan loop manual atau array_filter() yang memboroskan iterasi.

## Contoh Kode

```php
<?php

declare(strict_types=1);

$users = [
    ['name' => 'Afdal', 'role' => 'member', 'active' => true],
    ['name' => 'Bima', 'role' => 'admin', 'active' => true],
    ['name' => 'Citra', 'role' => 'editor', 'active' => false],
];

$firstAdmin = array_find(
    $users,
    static fn (array $user): bool => $user['role'] === 'admin'
);

$hasInactive = array_any(
    $users,
    static fn (array $user): bool => ! $user['active']
);
```
