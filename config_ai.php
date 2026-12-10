<?php
/**
 * config_ai.php
 * Konfigurasi API OpenRouter (Gratis / Free Tier) untuk AI Chatbot MANAJEMEN
 *
 * Cara menyimpan API Key secara aman (tidak ikut ter-push ke GitHub):
 * 1. Buka https://openrouter.ai/keys dan buat API Key gratis ("sk-or-v1-...").
 * 2. Buat file lokal "config_ai.local.php" di folder ini (sudah diabaikan oleh .gitignore) berisi:
 *      <?php
 *      define('OPENROUTER_API_KEY', 'sk-or-v1-ISI_KEY_ANDA_DI_SINI');
 *    atau set environment variable OPENROUTER_API_KEY di sistem Anda.
 */

if (is_file(__DIR__ . '/config_ai.local.php')) {
    require_once __DIR__ . '/config_ai.local.php';
}

if (!defined('OPENROUTER_API_KEY')) {
    define('OPENROUTER_API_KEY', getenv('OPENROUTER_API_KEY') ?: '');
}

// Model utama gratis dari OpenRouter (otomatis memilih model free terbaik yang sedang aktif)
define('OPENROUTER_MODEL', 'openrouter/free');

// Daftar model cadangan gratis aktif di OpenRouter apabila model utama sedang sibuk / rate-limit
define('OPENROUTER_FALLBACK_MODELS', [
    'google/gemma-4-26b-a4b-it:free',
    'google/gemma-4-31b-it:free',
    'nvidia/nemotron-3.5-lightning:free',
    'nvidia/nemotron-3-ultra-550b-a55b:free',
]);
