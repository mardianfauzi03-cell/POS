<?php
/**
 * Helper functions untuk kalkulasi harga
 * Digunakan untuk menghitung harga per kg dari produk beras
 */

/**
 * Ekstrak berat dalam kg dari nama produk
 * Contoh: "ramos 5kg" -> 5, "Beras Premium 10kg" -> 10
 * 
 * @param string $product_name Nama produk
 * @return float|null Berat dalam kg atau null jika tidak ditemukan
 */
function extract_kg_from_name($product_name) {
    // Pattern untuk mencari angka + "kg" (case insensitive)
    // Contoh: 5kg, 10kg, 25kg, 50kg, 5 kg, dll
    if (preg_match('/(\d+(?:\.\d+)?)\s*kg/i', $product_name, $matches)) {
        return floatval($matches[1]);
    }
    return null;
}

/**
 * Hitung harga modal per 1kg
 * 
 * @param float $harga_modal Harga modal total
 * @param string $product_name Nama produk (untuk ekstrak berat)
 * @param float|null $manual_kg Berat manual (opsional, override ekstraksi otomatis)
 * @return float|null Harga per kg atau null jika tidak bisa dihitung
 */
function calculate_price_per_kg($harga_modal, $product_name, $manual_kg = null) {
    $kg = $manual_kg ?? extract_kg_from_name($product_name);
    
    if ($kg !== null && $kg > 0) {
        return $harga_modal / $kg;
    }
    
    return null;
}

/**
 * Format tampilan harga per kg
 * 
 * @param float $harga_modal Harga modal total
 * @param string $product_name Nama produk
 * @param float|null $manual_kg Berat manual (opsional)
 * @return string Formatted string harga per kg atau empty string
 */
function format_price_per_kg($harga_modal, $product_name, $manual_kg = null) {
    $price_per_kg = calculate_price_per_kg($harga_modal, $product_name, $manual_kg);
    
    if ($price_per_kg !== null) {
        return 'Rp ' . number_format($price_per_kg, 0, ',', '.') . '/kg';
    }
    
    return '';
}

/**
 * Check apakah produk adalah beras (punya informasi kg)
 * 
 * @param string $product_name Nama produk
 * @return bool True jika produk punya informasi kg
 */
function is_rice_product($product_name) {
    return extract_kg_from_name($product_name) !== null;
}
