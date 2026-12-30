<?php

namespace App\Domain\Inspection\Dictionary;

class LocalTextDictionaryProvider implements DictionaryProviderInterface
{
    /**
     * Peta awalan konservatif ke kemungkinan huruf awal kata dasar yang luluh (K/T/S/P).
     *
     * @var array<string, list<string>>
     */
    private const PREFIX_RULES = [
        'meng' => ['', 'k'],
        'meny' => ['s'],
        'men' => ['', 't'],
        'mem' => ['', 'p'],
        'me' => [''],
        'peng' => ['', 'k'],
        'peny' => ['s'],
        'pen' => ['', 't'],
        'pem' => ['', 'p'],
        'per' => [''],
        'pe' => [''],
        'ber' => [''],
        'ter' => [''],
        'di' => [''],
        'ke' => [''],
        'se' => [''],
    ];

    /**
     * @var list<string>
     */
    private const PARTICLE_SUFFIXES = ['nya', 'lah', 'kah', 'tah', 'pun'];

    /**
     * @var list<string>
     */
    private const DERIVATION_SUFFIXES = ['kan', 'an', 'i'];

    private readonly string $dictionaryDirectory;

    private readonly ?string $explicitWordlistPath;

    private bool $loaded = false;

    private ?string $resolvedWordlistPath = null;

    /**
     * @var array<string, true>
     */
    private array $words = [];

    /**
     * @var array<string, true>
     */
    private array $technicalTerms = [];

    /**
     * @var array<string, string>
     */
    private array $nonStandardMap = [];

    public function __construct(
        ?string $dictionaryDirectory = null,
        ?string $wordlistPath = null,
    ) {
        $this->dictionaryDirectory = rtrim(
            $dictionaryDirectory ?? (dirname(__DIR__, 4).'/resources/dictionaries/id'),
            '/\\'
        );
        $this->explicitWordlistPath = $wordlistPath;
    }

    public function isAvailable(): bool
    {
        $this->ensureLoaded();

        return $this->words !== [];
    }

    public function contains(string $word): bool
    {
        $this->ensureLoaded();
        $normalized = $this->normalizeToken($word);

        if ($normalized === '' || $this->words === []) {
            return false;
        }

        if (str_contains($normalized, '-')) {
            $parts = array_values(array_filter(
                explode('-', $normalized),
                static fn (string $part): bool => $part !== ''
            ));

            if ($parts === []) {
                return false;
            }

            foreach ($parts as $part) {
                if (! isset($this->technicalTerms[$part]) && ! $this->matchesWordOrAffix($part)) {
                    return false;
                }
            }

            return true;
        }

        return $this->matchesWordOrAffix($normalized);
    }

    /**
     * @param  list<string>  $extraIgnoreTerms
     */
    public function isTechnicalOrIgnored(string $word, array $extraIgnoreTerms = []): bool
    {
        $this->ensureLoaded();
        $normalized = $this->normalizeToken($word);

        if ($normalized === '') {
            return true;
        }

        if (isset($this->technicalTerms[$normalized])) {
            return true;
        }

        if ($extraIgnoreTerms !== []) {
            foreach ($extraIgnoreTerms as $term) {
                if ($this->normalizeToken((string) $term) === $normalized) {
                    return true;
                }
            }
        }

        return false;
    }

    public function suggestStandardForm(string $word): ?string
    {
        $this->ensureLoaded();
        $normalized = $this->normalizeToken($word);

        if ($normalized === '') {
            return null;
        }

        return $this->nonStandardMap[$normalized] ?? null;
    }

    /**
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
    public function sourceInfo(): array
    {
        $this->ensureLoaded();

        $hasFullList = $this->words !== [];
        $isDic = $this->resolvedWordlistPath !== null
            && str_ends_with(strtolower($this->resolvedWordlistPath), '.dic');

        return [
            'name' => $hasFullList
                ? ($isDic ? 'Local Hunspell .dic (PHP parser)' : 'Local Indonesian Plain Wordlist')
                : 'Project Reference Maps Only (Full Wordlist Pending)',
            'license' => $hasFullList
                ? 'Lihat LICENSE/README pada direktori resources/dictionaries/id/'
                : 'Project-internal curated list',
            'wordlist_path' => $this->resolvedWordlistPath,
            'word_count' => count($this->words),
            'technical_terms_count' => count($this->technicalTerms),
            'non_standard_map_count' => count($this->nonStandardMap),
            'is_full_wordlist' => $hasFullList,
        ];
    }

    private function ensureLoaded(): void
    {
        if ($this->loaded) {
            return;
        }

        $this->loaded = true;
        $this->loadNonStandardMap();
        $this->loadTechnicalTerms();
        $this->loadWordlist();
    }

    private function loadNonStandardMap(): void
    {
        $path = $this->dictionaryDirectory.'/non_standard_map.php';

        if (! is_file($path)) {
            return;
        }

        $data = require $path;

        if (! is_array($data)) {
            return;
        }

        foreach ($data as $nonStandard => $standard) {
            $key = $this->normalizeToken((string) $nonStandard);
            $value = trim((string) $standard);

            if ($key !== '' && $value !== '') {
                $this->nonStandardMap[$key] = $value;
            }
        }
    }

    private function loadTechnicalTerms(): void
    {
        $path = $this->dictionaryDirectory.'/technical_terms.php';

        if (! is_file($path)) {
            return;
        }

        $data = require $path;

        if (! is_array($data)) {
            return;
        }

        foreach ($data as $term) {
            $normalized = $this->normalizeToken((string) $term);

            if ($normalized !== '') {
                $this->technicalTerms[$normalized] = true;
            }
        }
    }

    private function loadWordlist(): void
    {
        $candidates = $this->explicitWordlistPath !== null
            ? [$this->explicitWordlistPath]
            : [
                $this->dictionaryDirectory.'/id_ID.dic',
                $this->dictionaryDirectory.'/words.txt',
            ];

        $selectedPath = null;
        foreach ($candidates as $candidate) {
            if ($candidate !== '' && is_file($candidate) && is_readable($candidate)) {
                $selectedPath = $candidate;
                break;
            }
        }

        if ($selectedPath === null) {
            return;
        }

        $handle = fopen($selectedPath, 'rb');
        if ($handle === false) {
            return;
        }

        $isDicFormat = str_ends_with(strtolower($selectedPath), '.dic');
        $isFirstDataLine = true;

        try {
            while (($rawLine = fgets($handle)) !== false) {
                $line = trim($rawLine);

                if ($line === '' || str_starts_with($line, '#')) {
                    continue;
                }

                // Baris pertama file Hunspell .dic umumnya berisi jumlah entri
                if ($isDicFormat && $isFirstDataLine && ctype_digit($line)) {
                    $isFirstDataLine = false;
                    continue;
                }

                $isFirstDataLine = false;

                if ($isDicFormat) {
                    $parts = preg_split('/[\/\t\s]+/u', $line, 2);
                    $entry = is_array($parts) ? ($parts[0] ?? '') : $line;
                } else {
                    $entry = $line;
                }

                $normalized = $this->normalizeToken($entry);

                if ($normalized !== '') {
                    $this->words[$normalized] = true;
                }
            }
        } finally {
            fclose($handle);
        }

        $this->resolvedWordlistPath = $selectedPath;
    }

    private function matchesWordOrAffix(string $word): bool
    {
        if (isset($this->words[$word])) {
            return true;
        }

        $candidates = [$word];

        // Lepas partikel/klitik akhir terlebih dahulu (-nya, -lah, -kah, -tah, -pun)
        foreach (self::PARTICLE_SUFFIXES as $suffix) {
            if (str_ends_with($word, $suffix)) {
                $stem = mb_substr($word, 0, mb_strlen($word, 'UTF-8') - mb_strlen($suffix, 'UTF-8'), 'UTF-8');
                if (mb_strlen($stem, 'UTF-8') >= 3) {
                    $candidates[] = $stem;
                }
            }
        }

        // Kumpulkan kandidat tambahan tanpa akhiran derivatif (-kan, -an, -i)
        $expanded = $candidates;
        foreach ($candidates as $item) {
            if (isset($this->words[$item])) {
                return true;
            }

            foreach (self::DERIVATION_SUFFIXES as $suffix) {
                if (str_ends_with($item, $suffix)) {
                    $stem = mb_substr($item, 0, mb_strlen($item, 'UTF-8') - mb_strlen($suffix, 'UTF-8'), 'UTF-8');
                    if (mb_strlen($stem, 'UTF-8') >= 3) {
                        $expanded[] = $stem;
                        if (isset($this->words[$stem])) {
                            return true;
                        }
                    }
                }
            }
        }

        // Coba maksimal 2 lapis awalan (mis. memper-, diper-, keber-, keter-)
        foreach (array_unique($expanded) as $candidate) {
            if ($this->matchesWithPrefixes($candidate, 2)) {
                return true;
            }
        }

        return false;
    }

    private function matchesWithPrefixes(string $word, int $maxDepth): bool
    {
        if ($maxDepth <= 0) {
            return false;
        }

        $length = mb_strlen($word, 'UTF-8');

        foreach (self::PREFIX_RULES as $prefix => $restorations) {
            if (! str_starts_with($word, $prefix)) {
                continue;
            }

            $prefixLen = mb_strlen($prefix, 'UTF-8');
            if ($length - $prefixLen < 3) {
                continue;
            }

            $rest = mb_substr($word, $prefixLen, null, 'UTF-8');

            foreach ($restorations as $restore) {
                $candidate = $restore.$rest;

                if (isset($this->words[$candidate])) {
                    return true;
                }

                if ($maxDepth > 1 && $this->matchesWithPrefixes($candidate, $maxDepth - 1)) {
                    return true;
                }
            }
        }

        return false;
    }

    private function normalizeToken(string $word): string
    {
        $trimmed = trim($word);
        $trimmed = trim($trimmed, " \t\n\r\0\x0B.,;:!?\"'`()[]{}<>…–—");

        return mb_strtolower($trimmed, 'UTF-8');
    }
}