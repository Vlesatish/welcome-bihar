<?php
namespace App\Services;

use App\Config\Database;
use DomainException;

final class PanCorrection
{
    public const COMMON = ['address','email','mobile','photo','sign'];

    public static function extras(): array
    {
        return array_diff_key(self::FIELDS, array_flip(self::COMMON));
    }

    public static function commonLabel(): string
    {
        return implode(' + ', array_map(fn($key) => self::FIELDS[$key], self::COMMON));
    }

    public const FIELDS = [
        'name'=>'Name spelling', 'full'=>'Full name change', 'father'=>'Father’s name',
        'photo'=>'Photo', 'sign'=>'Signature', 'dob'=>'Date of birth',
        'gender'=>'Gender', 'address'=>'Address', 'mobile'=>'Mobile', 'email'=>'Email'
    ];

    public static function pricing(): array
    {
        $prices = [];
        $rows = Database::getConnection()->query("SELECT setting_key,setting_value FROM settings WHERE setting_key LIKE 'pan.correction.%'");
        foreach ($rows as $row) {
            $key = substr($row['setting_key'], strlen('pan.correction.'));
            $prices[$key] = json_decode($row['setting_value'], true, 512, JSON_THROW_ON_ERROR);
        }
        return $prices;
    }

    public static function selection($changes): array
    {
        if (!is_array($changes)) throw new DomainException('कम से कम एक बदलाव चुनें।');
        $selected = array_intersect_key(self::FIELDS, array_flip(self::COMMON));
        foreach ($changes as $key) {
            if (!is_string($key) || !isset(self::FIELDS[$key])) throw new DomainException('Invalid correction field.');
            $selected[$key] = self::FIELDS[$key];
        }
        if (isset($selected['name'],$selected['full'])) throw new DomainException('नाम की स्पेलिंग या पूरा नाम, इनमें से एक चुनें।');
        ksort($selected);
        return $selected;
    }

    public static function combinations(): array
    {
        $sets = [[]];
        foreach (array_keys(self::extras()) as $field) {
            foreach ($sets as $set) {
                if ($field === 'full' && in_array('name', $set, true)) continue;
                $sets[] = [...$set, $field];
            }
        }
        usort($sets, static fn($a,$b) => count($a) <=> count($b));
        $result = [];
        foreach ($sets as $set) {
            $key = implode('+', array_keys(self::selection($set)));
            $result[$key] = $set;
        }
        return $result;
    }

    // PartnerController wraps the entire form in one transaction.
    public static function saveRates(array $rows): void
    {
        $sets = self::combinations();
        $current = self::pricing();
        foreach ($rows as $key => $row) {
            if (!isset($sets[$key]) || !is_array($row)) throw new DomainException('Invalid combination.');
            $row['changes'] = $sets[$key];
            unset($row['saved_key']);
            $previous = $row['previous'] ?? '';
            $values = ($row['fee'] ?? '').'/'.($row['commission'] ?? '');
            if (!isset($row['remove']) && $values === $previous) continue;
            $price = $current[$key] ?? [];
            if ($previous !== ($price['fee'] ?? '').'/'.($price['commission'] ?? '')) {
                throw new DomainException('Rates changed. Refresh before saving.');
            }
            if (!isset($row['remove']) && $values === '/') {
                throw new DomainException('Use Disable to remove an existing rate.');
            }
            self::save($row);
        }
    }

    public static function save(array $post): void
    {
        $key = implode('+', array_keys(self::selection($post['changes'] ?? [])));
        // Preserve the original key when editing older saved combinations.
        if (isset($post['saved_key'])) {
            $original = $post['saved_key'];
            if (!isset(self::pricing()[$original])) throw new DomainException('Refresh the rate list.');
            $key = $original;
        }
        $db = Database::getConnection();
        if (isset($post['remove'])) {
            $db->prepare("DELETE FROM settings WHERE setting_key=?")->execute(['pan.correction.'.$key]);
            return;
        }
        $price = [];
        foreach (['fee','commission'] as $field) {
            $input = trim($post[$field] ?? '');
            if (!preg_match('/^[0-9]{1,7}(\.[0-9]{1,2})?$/D',$input)) throw new DomainException('Enter fee and commission in rupees.');
            $price[$field] = number_format((float)$input,2,'.','');
        }
        if ($price['fee'] <= 0 || $price['commission'] > $price['fee']) throw new DomainException('Fee must be positive and cover commission.');
        $db->prepare("INSERT INTO settings(setting_key,setting_value) VALUES(?,?) ON DUPLICATE KEY UPDATE setting_value=VALUES(setting_value)")
            ->execute(['pan.correction.'.$key,json_encode($price)]);
    }

    public static function quote(array $post): array
    {
        $pan = strtoupper(trim($post['existing_pan'] ?? ''));
        if (!preg_match('/^[A-Z]{5}[0-9]{4}[A-Z]$/D',$pan)) throw new DomainException('सही PAN नंबर भरें।');
        $selected = self::selection($post['changes'] ?? []);
        $key = implode('+', array_keys($selected));
        $price = self::pricing()[$key] ?? null;
        if (!$price || ($post['quoted_fee'] ?? '') !== $price['fee']) throw new DomainException('इस चयन की फीस उपलब्ध नहीं है या बदल गई है। फॉर्म दोबारा खोलें।');
        return [$price,['existing_pan'=>$pan,'correction_fields'=>implode(', ', $selected)]];
    }
}
