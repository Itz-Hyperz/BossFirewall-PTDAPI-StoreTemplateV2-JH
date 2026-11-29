# BossFirewall-PTDAPI-StoreTemplateV2-JH
Jake Hamblin Store Template V2 script to search members in the API for Protect The Developers to stop leakers from buying products.

Put the `ptd_firewall.php` file in your root directory WITH YOUR config.php file in Jake Hamblins Store Template V2 folder.

Then, edit your `config.php` file and add `require_once __DIR__ . '/ptd_firewall.php';` to the bottom of it while **still inside** the `?>` brace.

```php
  require_once __DIR__ . '/ptd_firewall.php';
?>
```

`config.php`

![example](https://cdn.boss.software/u/main/bciHDcd.png)
