<?php

namespace App\Domain\Inspection\Dictionary;

interface DictionaryProviderInterface
{
    /**
     * Bernilai true apabila daftar kata dasar utama (bukan hanya daftar istilah teknis)
     * sudah tersedia dan berhasil dimuat.
     */
    public function isAvailable(): bool;

    /**
     * Memeriksa apakah kata dikenal pada kamus utama (termasuk bentuk berimbuhan dasar/kata ulang).
     */
    public function contains(string $word): bool;

    /**
     * Memeriksa apakah kata termasuk istilah teknis TKJ/OTKP/PKL atau daftar pengecualian tambahan.
     *
     * @param  list<string>  $extraIgnoreTerms
     */
    public function isTechnicalOrIgnored(string $word, array $extraIgnoreTerms = []): bool;

    /**
     * Mengembalikan bentuk baku yang disarankan untuk kata tidak baku yang teridentifikasi pasti,
     * atau null bila tidak tercatat pada peta kata tidak baku.
     */
    public function suggestStandardForm(string $word): ?string;

    /**
     * Mengembalikan metadata sumber kamus untuk transparansi dan atribusi hasil pemeriksaan.
     *
     * @return array{
     *     name: string,
     *     license: string,
     *     wordlist_path: ?string,
     *     word_count: int,
     *     technical_terms_count: int,
     *     non_standard_map_count: int,
     *     is_full_wordlist: bool
     * }
     */
    public function sourceInfo(): array;
}