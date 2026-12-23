<?php

/**
 * @file plugins/generic/docxConverter/classes/DocxLanguageDetector.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University Library
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v2.
 *
 * @brief Detects the language of the text of a DOCX by counting very frequent words that are
 *   distinctive of each language.
 *
 * OJS 3.5 submission files have no language, and the language Word stores (w:lang) is the one of
 * the spell checker, often wrong (Spanish articles marked as en-US). The text is a reliable source:
 * the words of each list are frequent in its language and are not common words in the others, so the
 * counts of different languages do not overlap.
 */

namespace APP\plugins\generic\docxConverter\classes;

use ZipArchive;

class DocxLanguageDetector
{
    /** Words read from the start of the document */
    public const MAX_WORDS = 3000;

    /** Minimum matches of the detected language */
    public const MIN_MATCHES = 15;

    /** The detected language must have at least this many times the matches of the second one */
    public const MIN_RATIO = 3;

    /**
     * Frequent words of each language that are not common words in the other ones (two-letter code).
     * Shared words ("de", "que", "a", "se", "para"...) are left out on purpose.
     */
    public const WORDS = [
        'es' => [
            'el', 'la', 'los', 'las', 'y', 'del', 'un', 'una', 'en', 'con', 'pero', 'más', 'sus', 'su',
            'al', 'lo', 'muy', 'también', 'sin', 'cuando', 'donde', 'hay', 'fue', 'son', 'están', 'puede',
            'pueden', 'hasta', 'según', 'sino', 'otros', 'otras', 'ese', 'esa', 'esos', 'esas', 'cual',
            'cuales', 'él', 'ella', 'ellos', 'ellas', 'mismo', 'misma', 'así', 'aunque', 'dicho', 'dicha',
            'mientras', 'tiene', 'tienen', 'había', 'han', 'estos', 'aquí', 'ya', 'nuestro', 'nuestra',
        ],
        'en' => [
            'the', 'of', 'and', 'to', 'in', 'is', 'that', 'for', 'it', 'was', 'with', 'be', 'by', 'on',
            'not', 'this', 'are', 'or', 'from', 'at', 'which', 'but', 'have', 'an', 'they', 'were', 'their',
            'been', 'has', 'its', 'these', 'than', 'other', 'into', 'such', 'between', 'can', 'also', 'more',
            'all', 'we', 'our', 'there', 'would', 'when', 'what', 'who', 'how', 'only', 'both', 'each',
            'however', 'through', 'should', 'may', 'will', 'about', 'after', 'those', 'within', 'while',
        ],
        'pt' => [
            'os', 'e', 'do', 'da', 'das', 'em', 'um', 'uma', 'na', 'nas', 'com', 'não', 'são', 'pelo',
            'pela', 'pelos', 'pelas', 'ao', 'aos', 'à', 'às', 'mais', 'foi', 'estão', 'também', 'seu',
            'sua', 'seus', 'suas', 'ele', 'ela', 'eles', 'elas', 'isso', 'isto', 'esse', 'essa', 'muito',
            'já', 'até', 'quando', 'onde', 'há', 'pode', 'podem', 'ainda', 'então', 'num', 'numa', 'deste',
            'desta', 'neste', 'nesta', 'através', 'tem', 'têm', 'outros', 'outras', 'nosso', 'nossa',
        ],
    ];

    /**
     * Language of the DOCX among $languages (two-letter codes), or null when it can not be told
     * (unreadable file, short or bilingual text, or no word list for the languages).
     *
     * @return array{lang: ?string, scores: array<string,int>, words: int}
     */
    public static function detect(string $docxPath, array $languages): array
    {
        $result = ['lang' => null, 'scores' => [], 'words' => 0];
        $languages = array_values(array_intersect(array_unique($languages), array_keys(self::WORDS)));
        if (!$languages) {
            return $result;
        }

        $words = self::readWords($docxPath);
        $result['words'] = count($words);
        if (!$words) {
            return $result;
        }

        $scores = [];
        foreach ($languages as $lang) {
            $list = array_flip(self::exclusiveWords($lang, $languages));
            $scores[$lang] = 0;
            foreach ($words as $word) {
                if (isset($list[$word])) {
                    $scores[$lang]++;
                }
            }
        }
        arsort($scores);
        $result['scores'] = $scores;

        $ranked = array_keys($scores);
        $best = $scores[$ranked[0]];
        $second = isset($ranked[1]) ? $scores[$ranked[1]] : 0;
        if ($best >= self::MIN_MATCHES && $best >= self::MIN_RATIO * max(1, $second)) {
            $result['lang'] = $ranked[0];
        }
        return $result;
    }

    /**
     * Words of $lang that are not in the list of any other compared language.
     */
    protected static function exclusiveWords(string $lang, array $languages): array
    {
        $others = [];
        foreach ($languages as $other) {
            if ($other !== $lang) {
                $others = array_merge($others, self::WORDS[$other]);
            }
        }
        return array_values(array_diff(self::WORDS[$lang], $others));
    }

    /**
     * Lowercase words of the main text of the DOCX (word/document.xml only: no images are read),
     * without the field codes (Zotero, Mendeley, cross-references).
     */
    protected static function readWords(string $docxPath): array
    {
        $zip = new ZipArchive();
        if ($zip->open($docxPath) !== true) {
            return [];
        }
        $xml = $zip->getFromName('word/document.xml');
        $zip->close();
        if ($xml === false) {
            return [];
        }

        $xml = preg_replace('#<w:(instrText|delText|delInstrText)\b[^>]*>.*?</w:\1>#s', ' ', $xml);
        $xml = str_replace(['</w:p>', '<w:tab/>', '<w:br/>'], ' ', $xml);
        $text = mb_strtolower(html_entity_decode(strip_tags($xml), ENT_QUOTES | ENT_XML1, 'UTF-8'), 'UTF-8');
        preg_match_all('/\p{L}+/u', $text, $matches);
        return array_slice($matches[0], 0, self::MAX_WORDS);
    }
}
