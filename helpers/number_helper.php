<?php
/**
 * Number & Rupiah Nominal Normalization Helper
 * Menormalisasi input nominal Rupiah (10.000, 100.000, Rp 1.000.000) maupun angka mentah
 * menjadi float yang aman sebelum validasi dan penyimpanan database.
 */

if (!function_exists('parseRupiahNominal')) {
    function parseRupiahNominal($value, bool $allowNegative = false, float $maxAbs = 999999999999.0): float
    {
        if (is_int($value) || is_float($value)) {
            $num = (float)$value;
        } else {
            $raw = trim((string)$value);
            if ($raw === '') {
                return 0.0;
            }
            $raw = preg_replace('/^(?:rp\.?|idr)\s*/i', '', $raw);
            $raw = str_replace([' ', "\xc2\xa0"], '', $raw);

            $isNeg = false;
            if (strpos($raw, '-') === 0) {
                $isNeg = true;
                $raw = substr($raw, 1);
            }

            if ($raw === '') {
                return 0.0;
            }

            if (strpos($raw, ',') !== false) {
                $raw = str_replace('.', '', $raw);
                $raw = str_replace(',', '.', $raw);
            } elseif (preg_match('/^\d{1,3}(\.\d{3})+$/', $raw)) {
                $raw = str_replace('.', '', $raw);
            } elseif (substr_count($raw, '.') > 1) {
                $raw = str_replace('.', '', $raw);
            }

            $raw = preg_replace('/[^0-9.]/', '', $raw);
            $num = $raw === '' ? 0.0 : (float)$raw;
            if ($isNeg) {
                $num = -$num;
            }
        }

        if (!is_finite($num)) {
            return 0.0;
        }
        if (!$allowNegative && $num < 0) {
            $num = 0.0;
        }
        if (abs($num) > $maxAbs) {
            $num = $num < 0 ? -$maxAbs : $maxAbs;
        }
        return round($num, 2);
    }
}
