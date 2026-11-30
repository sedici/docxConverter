<?php

/**
 * @file plugins/generic/docxConverter/classes/PublicationJatsWriter.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University Library
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v2.
 *
 * @brief Writes the result of a DOCX conversion into the JATS XML of a publication.
 *
 * The publication's JATS holds the main article (front, body, back) and one
 * <sub-article article-type="translation" xml:lang="xx"> per translation. The
 * DOM methods of this class do not depend on OJS; only syncImages() uses the
 * OJS repositories.
 */

namespace APP\plugins\generic\docxConverter\classes;

use APP\core\Application;
use APP\facades\Repo;
use APP\submission\Submission;
use DOMDocument;
use DOMElement;
use DOMNode;
use DOMXPath;
use Exception;
use Normalizer;
use PKP\context\Context;
use PKP\db\DAORegistry;
use PKP\submissionFile\SubmissionFile;

class PublicationJatsWriter
{
    public const XLINK_NS = 'http://www.w3.org/1999/xlink';
    public const XML_NS = 'http://www.w3.org/XML/1998/namespace';

    /** The publication's JATS document, null until the main article exists */
    protected ?DOMDocument $doc = null;

    /** Image names of the last written part: original basename => basename in the JATS */
    protected array $imageNames = [];

    /**
     * @param ?string $jatsXml content of the existing JATS file of the publication, null if there is none
     * @param string $mainLang two-letter language of the main article
     *
     * @throws Exception if the existing JATS cannot be parsed or has no <article> root
     */
    public function __construct(?string $jatsXml, protected string $mainLang)
    {
        if ($jatsXml !== null) {
            $this->doc = static::loadXml($jatsXml);
        }
    }

    /**
     * Two-letter ISO 639-1 language for an OJS locale (es, en, pt_BR -> pt).
     */
    public static function localeToLang(string $locale): string
    {
        return strtolower(explode('_', str_replace('-', '_', $locale))[0]);
    }

    /**
     * Two-letter language of the main article of a JATS (<article xml:lang>), '' when absent or unreadable.
     */
    public static function mainLangOf(string $jatsXml): string
    {
        try {
            $doc = static::loadXml($jatsXml);
        } catch (\Throwable $e) {
            return '';
        }
        return static::localeToLang($doc->documentElement->getAttributeNS(self::XML_NS, 'lang'));
    }

    /**
     * Parse an XML string without loading the DTD nor accessing the network.
     *
     * @throws Exception
     */
    public static function loadXml(string $xml): DOMDocument
    {
        $doc = new DOMDocument('1.0', 'utf-8');
        $doc->preserveWhiteSpace = true;
        $previous = libxml_use_internal_errors(true);
        $loaded = $doc->loadXML($xml, LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        if (!$loaded || !$doc->documentElement || $doc->documentElement->nodeName !== 'article') {
            throw new Exception('The JATS XML is not a valid <article> document');
        }
        return $doc;
    }

    public function hasDocument(): bool
    {
        return $this->doc !== null;
    }

    public function getDocument(): ?DOMDocument
    {
        return $this->doc;
    }

    public function saveXML(): string
    {
        return $this->doc ? $this->doc->saveXML() : '';
    }

    /**
     * Whether the document has a translation sub-article for the language.
     */
    public function hasTranslation(string $lang): bool
    {
        return $this->doc !== null && $this->getTranslation($lang) !== null;
    }

    /**
     * Image names of the last written part: original basename => basename used in the JATS.
     */
    public function getImageNames(): array
    {
        return $this->imageNames;
    }

    /**
     * Basenames of every image referenced by a <graphic> or <inline-graphic> of the whole document.
     */
    public function getGraphicHrefs(): array
    {
        if (!$this->doc) {
            return [];
        }
        $hrefs = [];
        foreach ($this->xpath()->query('//graphic | //inline-graphic') as $graphic) {
            /** @var DOMElement $graphic */
            $href = $graphic->getAttributeNS(self::XLINK_NS, 'href');
            if ($href !== '') {
                $hrefs[basename($href)] = true;
            }
        }
        return array_keys($hrefs);
    }

    /**
     * Write the main article.
     *
     * Without JATS, the converted document becomes the JATS. Otherwise only
     * /article/body and /article/back are replaced: front and sub-articles are kept.
     */
    public function replaceMain(DOMDocument $converted): void
    {
        $convertedXpath = new DOMXPath($converted);

        if (!$this->doc) {
            $this->doc = static::loadXml($converted->saveXML());
            $root = $this->doc->documentElement;
            if (!$root->hasAttributeNS(self::XML_NS, 'lang')) {
                $root->setAttributeNS(self::XML_NS, 'xml:lang', $this->mainLang);
            }
            $this->ensureXlinkNamespace();
            $this->imageNames = $this->collectImageNames($this->xpath()->query('/article/body | /article/back'), null);
            $this->ensureXrefIds();
            return;
        }

        $this->ensureXlinkNamespace();
        $xpath = $this->xpath();
        $article = $this->doc->documentElement;
        if (!$article->hasAttributeNS(self::XML_NS, 'lang')) {
            $article->setAttributeNS(self::XML_NS, 'xml:lang', $this->mainLang);
        }

        // Keep the old references to repair the citations of the translations afterwards
        $oldRefs = [];
        foreach ($xpath->query('/article/back/ref-list//ref[@id]') as $ref) {
            /** @var DOMElement $ref */
            $oldRefs[$ref->getAttribute('id')] = $ref->cloneNode(true);
        }

        foreach ($xpath->query('/article/body | /article/back') as $old) {
            $article->removeChild($old);
        }

        $fragment = [];
        foreach (['body', 'back'] as $name) {
            $node = $convertedXpath->query('/article/' . $name)->item(0);
            if ($node) {
                $fragment[] = $this->doc->importNode($node, true);
            }
        }

        $this->renumberIds($fragment);

        // body and back go after front and before floats-group / sub-article / response
        $anchor = null;
        foreach ($article->childNodes as $child) {
            if ($child instanceof DOMElement && $child->nodeName !== 'front') {
                $anchor = $child;
                break;
            }
        }
        foreach ($fragment as $node) {
            $article->insertBefore($node, $anchor);
        }
        $this->imageNames = $this->collectImageNames($fragment, null);

        $this->repairTranslationCitations($oldRefs);
        $this->ensureXrefIds();
    }

    /**
     * Create or replace the translation sub-article of a language.
     *
     * @param string $title article title in that language, used for a new front-stub
     *
     * @throws Exception if the main article does not exist yet
     */
    public function upsertTranslation(DOMDocument $converted, string $lang, ?string $title = null): void
    {
        if (!$this->doc) {
            throw new Exception('The main article must be converted before its translations');
        }
        $this->ensureXlinkNamespace();
        $convertedXpath = new DOMXPath($converted);
        $article = $this->doc->documentElement;

        $subArticle = $this->getTranslation($lang);
        if ($subArticle) {
            foreach (iterator_to_array($subArticle->childNodes) as $child) {
                if ($child instanceof DOMElement && in_array($child->nodeName, ['body', 'back'])) {
                    $subArticle->removeChild($child);
                }
            }
        } else {
            $subArticle = $this->doc->createElement('sub-article');
            $subArticle->setAttribute('article-type', 'translation');
            $subArticle->setAttribute('id', $this->nextSubArticleId());
            $subArticle->setAttributeNS(self::XML_NS, 'xml:lang', $lang);
            $last = $this->xpath()->query('/article/sub-article')->item(
                $this->xpath()->query('/article/sub-article')->length - 1
            );
            if ($last) {
                $article->insertBefore($subArticle, $last->nextSibling);
            } else {
                $article->appendChild($subArticle);
            }
        }

        $frontStub = null;
        foreach ($subArticle->childNodes as $child) {
            if ($child instanceof DOMElement && in_array($child->nodeName, ['front-stub', 'front'])) {
                $frontStub = $child;
                break;
            }
        }
        if (!$frontStub) {
            $frontStub = $this->doc->createElement('front-stub');
            if ($title !== null && trim($title) !== '') {
                $titleGroup = $this->doc->createElement('title-group');
                $articleTitle = $this->doc->createElement('article-title');
                $articleTitle->appendChild($this->doc->createTextNode(trim($title)));
                $titleGroup->appendChild($articleTitle);
                $frontStub->appendChild($titleGroup);
            }
            $subArticle->insertBefore($frontStub, $subArticle->firstChild);
        }

        $body = $convertedXpath->query('/article/body')->item(0);
        $back = $convertedXpath->query('/article/back')->item(0);
        $body = $body ? $this->doc->importNode($body, true) : $this->doc->createElement('body');
        $back = $back ? $this->doc->importNode($back, true) : null;

        // Images of a translation are prefixed with its language: image1.png -> en-image1.png
        $this->imageNames = $this->collectImageNames(array_filter([$body, $back]), $lang);

        // References with an equivalent in the main article are cited from the main ref-list
        $refMap = [];
        if ($back) {
            $refMap = $this->mapReferencesToMain($back);
            $this->removeEmptyRefLists($back);
        }
        $fragment = [$body];
        if ($back && $this->hasElementChildren($back)) {
            $fragment[] = $back;
        }

        $this->renumberIds($fragment, $refMap);

        $anchor = $frontStub->nextSibling;
        foreach ($fragment as $node) {
            $subArticle->insertBefore($node, $anchor);
        }
        $this->ensureXrefIds();
    }

    /**
     * Give an @id to every <xref> that has none (docx2jats creates them without it).
     *
     * JATSParser's citation table and the custom citations of the HTML are keyed by the
     * xref @id: without it every citation shares the empty key. The ids are random, not
     * sequential: after converting a part again its citations get new ids, so a citation table
     * saved for the old ones can never be applied to different citations. Existing ids are kept.
     */
    protected function ensureXrefIds(): void
    {
        $used = $this->collectIds();
        foreach ($this->xpath()->query('//xref[not(@id) or @id=""]') as $xref) {
            /** @var DOMElement $xref */
            do {
                $id = 'xref-' . bin2hex(random_bytes(4));
            } while (isset($used[$id]));
            $used[$id] = true;
            $xref->setAttribute('id', $id);
        }
    }

    /**
     * Replace the dependent image files of the JATS with the images of the conversion (C6).
     *
     * @param array $mediaFiles path in the DOCX => binary content
     */
    public function syncImages(SubmissionFile $jatsFile, Submission $submission, Context $context, array $mediaFiles): void
    {
        $dependents = Repo::submissionFile()
            ->getCollector()
            ->filterBySubmissionIds([$submission->getId()])
            ->filterByAssoc(Application::ASSOC_TYPE_SUBMISSION_FILE, [$jatsFile->getId()])
            ->filterByFileStages([SubmissionFile::SUBMISSION_FILE_DEPENDENT])
            ->includeDependentFiles(true)
            ->getMany();

        $byName = [];
        foreach ($dependents as $dependent) {
            foreach ((array) $dependent->getData('name') as $name) {
                if ($name) {
                    $byName[$name] = $dependent;
                }
            }
        }

        $locales = array_values(array_unique(array_merge(
            (array) $context->getSupportedLocales(),
            (array) $context->getSupportedSubmissionLocales()
        )));
        $submissionDir = Repo::submissionFile()->getSubmissionDir($context->getId(), $submission->getId());
        $imageGenreId = $this->getImageGenreId($context->getId());

        foreach ($mediaFiles as $path => $content) {
            $originalName = basename($path);
            if (!isset($this->imageNames[$originalName])) {
                continue; // not referenced by a <graphic> of the converted part
            }
            $name = $this->imageNames[$originalName];

            $tmpFile = tempnam(sys_get_temp_dir(), 'docxConverter');
            file_put_contents($tmpFile, $content);
            $mimetype = (string) mime_content_type($tmpFile);
            if (!str_starts_with($mimetype, 'image/') || (!isset($byName[$name]) && !$imageGenreId)) {
                unlink($tmpFile);
                continue;
            }
            $extension = strtolower(pathinfo($name, PATHINFO_EXTENSION)) ?: 'bin';
            $fileId = app()->get('file')->add($tmpFile, $submissionDir . '/' . uniqid() . '.' . $extension);
            unlink($tmpFile);

            if (isset($byName[$name])) {
                // Same name: new revision of the existing dependent file
                Repo::submissionFile()->edit($byName[$name], ['fileId' => $fileId]);
                continue;
            }

            $dependent = Repo::submissionFile()->newDataObject([
                'fileId' => $fileId,
                'assocType' => Application::ASSOC_TYPE_SUBMISSION_FILE,
                'assocId' => $jatsFile->getId(),
                'fileStage' => SubmissionFile::SUBMISSION_FILE_DEPENDENT,
                'submissionId' => $submission->getId(),
                'genreId' => $imageGenreId,
                'name' => array_fill_keys($locales, $name),
            ]);
            $newId = Repo::submissionFile()->add($dependent);
            $byName[$name] = Repo::submissionFile()->get($newId);
        }

        // Remove the images that no <graphic> of the document references any more.
        // Only images: other dependent files are supplementary material.
        $referenced = array_flip($this->getGraphicHrefs());
        foreach ($dependents as $dependent) {
            if (!str_starts_with((string) $dependent->getData('mimetype'), 'image/')) {
                continue;
            }
            $names = array_filter((array) $dependent->getData('name'));
            if (!array_intersect_key(array_flip($names), $referenced)) {
                Repo::submissionFile()->delete($dependent);
            }
        }
    }

    /**
     * Id of the IMAGE genre for dependent files of the context, if any.
     */
    protected function getImageGenreId(int $contextId): ?int
    {
        $genreDao = DAORegistry::getDAO('GenreDAO'); /** @var \PKP\submission\GenreDAO $genreDao */
        $genres = $genreDao->getByDependenceAndContextId(true, $contextId);
        while ($genre = $genres->next()) {
            if ($genre->getKey() === 'IMAGE') {
                return (int) $genre->getId();
            }
        }
        return null;
    }

    protected function xpath(): DOMXPath
    {
        return new DOMXPath($this->doc);
    }

    protected function ensureXlinkNamespace(): void
    {
        $root = $this->doc->documentElement;
        if (!$root->hasAttribute('xmlns:xlink')) {
            $root->setAttributeNS('http://www.w3.org/2000/xmlns/', 'xmlns:xlink', self::XLINK_NS);
        }
    }

    protected function getTranslation(string $lang): ?DOMElement
    {
        $lang = strtolower($lang);
        foreach ($this->xpath()->query("/article/sub-article[@article-type='translation']") as $subArticle) {
            /** @var DOMElement $subArticle */
            if (static::localeToLang($subArticle->getAttributeNS(self::XML_NS, 'lang')) === $lang) {
                return $subArticle;
            }
        }
        return null;
    }

    /**
     * Next free sub-article id: s1, s2...
     */
    protected function nextSubArticleId(): string
    {
        $used = $this->collectIds();
        $max = 0;
        foreach ($this->xpath()->query('/article/sub-article[@id]') as $subArticle) {
            if (preg_match('/^s(\d+)$/', $subArticle->getAttribute('id'), $matches)) {
                $max = max($max, (int) $matches[1]);
            }
        }
        do {
            $id = 's' . (++$max);
        } while (isset($used[$id]));
        return $id;
    }

    /**
     * Rewrite the image hrefs of a fragment and return original basename => basename in the JATS.
     *
     * @param iterable<DOMNode> $nodes
     * @param ?string $lang prefix for translations, null for the main article
     */
    protected function collectImageNames(iterable $nodes, ?string $lang): array
    {
        $names = [];
        foreach ($nodes as $node) {
            $graphics = (new DOMXPath($node->ownerDocument))->query('descendant-or-self::graphic | descendant-or-self::inline-graphic', $node);
            foreach ($graphics as $graphic) {
                /** @var DOMElement $graphic */
                $href = $graphic->getAttributeNS(self::XLINK_NS, 'href');
                if ($href === '' || preg_match('#^[a-z][a-z0-9+.-]*://#i', $href)) {
                    continue;
                }
                $original = basename($href);
                $name = $lang === null ? $original : $lang . '-' . $original;
                $names[$original] = $name;
                if ($name !== $href) {
                    $graphic->setAttributeNS(self::XLINK_NS, 'xlink:href', $name);
                }
            }
        }
        return $names;
    }

    /**
     * Remove from a translation back the references with an equivalent in the main
     * ref-list and return translation ref id => main ref id (C5).
     */
    protected function mapReferencesToMain(DOMElement $back): array
    {
        $mainKeys = ['doi' => [], 'text' => []];
        foreach ($this->xpath()->query('/article/back/ref-list//ref[@id]') as $ref) {
            /** @var DOMElement $ref */
            [$doi, $text] = static::referenceKeys($ref);
            if ($doi !== null && !isset($mainKeys['doi'][$doi])) {
                $mainKeys['doi'][$doi] = $ref->getAttribute('id');
            }
            if ($text !== '' && !isset($mainKeys['text'][$text])) {
                $mainKeys['text'][$text] = $ref->getAttribute('id');
            }
        }

        $map = [];
        $refs = (new DOMXPath($back->ownerDocument))->query('descendant::ref-list//ref[@id]', $back);
        foreach (iterator_to_array($refs) as $ref) {
            /** @var DOMElement $ref */
            $mainId = static::findEquivalent($ref, $mainKeys);
            if ($mainId !== null) {
                $map[$ref->getAttribute('id')] = $mainId;
                $ref->parentNode->removeChild($ref);
            }
        }
        return $map;
    }

    /**
     * After replacing the main back, point the citations of the translations to the
     * new main references. A reference that no longer exists in the main article is
     * copied to the back of the translation that cites it.
     *
     * @param array<string,DOMElement> $oldRefs old main ref id => detached copy of the ref
     */
    protected function repairTranslationCitations(array $oldRefs): void
    {
        if (!$oldRefs) {
            return;
        }
        $xpath = $this->xpath();
        $mainKeys = ['doi' => [], 'text' => []];
        $mainIds = [];
        foreach ($xpath->query('/article/back/ref-list//ref[@id]') as $ref) {
            /** @var DOMElement $ref */
            $mainIds[$ref->getAttribute('id')] = true;
            [$doi, $text] = static::referenceKeys($ref);
            if ($doi !== null && !isset($mainKeys['doi'][$doi])) {
                $mainKeys['doi'][$doi] = $ref->getAttribute('id');
            }
            if ($text !== '' && !isset($mainKeys['text'][$text])) {
                $mainKeys['text'][$text] = $ref->getAttribute('id');
            }
        }

        foreach ($xpath->query('/article/sub-article') as $subArticle) {
            /** @var DOMElement $subArticle */
            $ownIds = [];
            foreach ($xpath->query('descendant-or-self::*[@id]', $subArticle) as $element) {
                $ownIds[$element->getAttribute('id')] = true;
            }

            $map = [];
            $missing = [];
            foreach ($xpath->query('descendant::*[@rid]', $subArticle) as $element) {
                foreach (preg_split('/\s+/', trim($element->getAttribute('rid'))) as $rid) {
                    if ($rid === '' || isset($ownIds[$rid]) || isset($map[$rid]) || isset($missing[$rid]) || !isset($oldRefs[$rid])) {
                        continue;
                    }
                    $newId = static::findEquivalent($oldRefs[$rid], $mainKeys);
                    if ($newId !== null) {
                        $map[$rid] = $newId;
                    } else {
                        $missing[$rid] = true;
                    }
                }
            }

            if ($missing) {
                $copies = [];
                foreach (array_keys($missing) as $rid) {
                    $copies[] = $oldRefs[$rid]->cloneNode(true);
                }
                $map += $this->renumberIds($copies);
                $refList = $this->getOrCreateRefList($subArticle);
                foreach ($copies as $copy) {
                    $refList->appendChild($copy);
                }
            }

            if ($map) {
                foreach ($xpath->query('descendant::*[@rid]', $subArticle) as $element) {
                    static::rewriteRid($element, $map);
                }
            }
        }
    }

    protected function getOrCreateRefList(DOMElement $subArticle): DOMElement
    {
        $back = null;
        foreach ($subArticle->childNodes as $child) {
            if ($child instanceof DOMElement && $child->nodeName === 'back') {
                $back = $child;
            }
        }
        if (!$back) {
            $back = $this->doc->createElement('back');
            $body = null;
            foreach ($subArticle->childNodes as $child) {
                if ($child instanceof DOMElement && $child->nodeName === 'body') {
                    $body = $child;
                }
            }
            $subArticle->insertBefore($back, $body ? $body->nextSibling : null);
        }
        foreach ($back->childNodes as $child) {
            if ($child instanceof DOMElement && $child->nodeName === 'ref-list') {
                return $child;
            }
        }
        return $back->appendChild($this->doc->createElement('ref-list'));
    }

    /**
     * Make the ids of a fragment (not yet inserted) unique in the document (C4).
     *
     * An id that already exists in the document gets the same non-numeric prefix
     * and the next free integer; the @rid of the fragment are rewritten.
     *
     * @param DOMElement[] $fragment detached nodes owned by the document
     * @param array $preMap fragment id => id already present in the document (references mapped to the main article)
     *
     * @return array old id => new id of the renamed ids
     */
    protected function renumberIds(array $fragment, array $preMap = []): array
    {
        $docIds = $this->collectIds();
        $elements = [];
        // Ids taken: the rest of the document and every id of the fragment
        $taken = $docIds;
        foreach ($fragment as $root) {
            foreach ((new DOMXPath($this->doc))->query('descendant-or-self::*[@id]', $root) as $element) {
                /** @var DOMElement $element */
                $elements[] = $element;
                $taken[$element->getAttribute('id')] = true;
            }
        }

        $map = [];
        $seen = [];
        $next = [];
        foreach ($elements as $element) {
            $id = $element->getAttribute('id');
            if (!isset($docIds[$id]) && !isset($seen[$id])) {
                $seen[$id] = true;
                continue;
            }
            $newId = $this->nextFreeId($id, $taken, $next);
            $taken[$newId] = true;
            $element->setAttribute('id', $newId);
            // A repeated id inside the fragment keeps the citations pointing to its first occurrence
            if (!isset($seen[$id])) {
                $map[$id] = $newId;
                $seen[$id] = true;
            }
        }

        $rewrite = $map + $preMap;
        if ($rewrite) {
            foreach ($fragment as $root) {
                foreach ((new DOMXPath($this->doc))->query('descendant-or-self::*[@rid]', $root) as $element) {
                    static::rewriteRid($element, $rewrite);
                }
            }
        }

        return $map;
    }

    /**
     * Same non-numeric prefix + next free integer: fig1 -> fig7, sec-2 -> sec-9.
     */
    protected function nextFreeId(string $id, array $used, array &$next): string
    {
        $prefix = preg_match('/^(.*?)(\d+)$/', $id, $matches) ? $matches[1] : $id;
        if (!isset($next[$prefix])) {
            $max = 0;
            $pattern = '/^' . preg_quote($prefix, '/') . '(\d+)$/';
            foreach (array_keys($used) as $usedId) {
                if (preg_match($pattern, (string) $usedId, $m)) {
                    $max = max($max, (int) $m[1]);
                }
            }
            $next[$prefix] = $max + 1;
        }
        do {
            $candidate = $prefix . $next[$prefix]++;
        } while (isset($used[$candidate]));
        return $candidate;
    }

    /**
     * @return array<string,true> every @id of the document
     */
    protected function collectIds(): array
    {
        $ids = [];
        foreach ($this->xpath()->query('//*[@id]') as $element) {
            $ids[$element->getAttribute('id')] = true;
        }
        return $ids;
    }

    protected static function rewriteRid(DOMElement $element, array $map): void
    {
        $tokens = preg_split('/\s+/', trim($element->getAttribute('rid')));
        $changed = false;
        foreach ($tokens as $i => $token) {
            if (isset($map[$token])) {
                $tokens[$i] = $map[$token];
                $changed = true;
            }
        }
        if ($changed) {
            $element->setAttribute('rid', implode(' ', array_unique($tokens)));
        }
    }

    /**
     * @param array{doi: array<string,string>, text: array<string,string>} $keys
     */
    protected static function findEquivalent(DOMElement $ref, array $keys): ?string
    {
        [$doi, $text] = static::referenceKeys($ref);
        if ($doi !== null && isset($keys['doi'][$doi])) {
            return $keys['doi'][$doi];
        }
        if ($text !== '' && isset($keys['text'][$text])) {
            return $keys['text'][$text];
        }
        return null;
    }

    /**
     * DOI (lowercase) and normalized text of a reference.
     *
     * @return array{0: ?string, 1: string}
     */
    public static function referenceKeys(DOMElement $ref): array
    {
        $xpath = new DOMXPath($ref->ownerDocument);

        $doi = null;
        $pubId = $xpath->query("descendant::pub-id[@pub-id-type='doi']", $ref)->item(0);
        if ($pubId) {
            $doi = static::extractDoi($pubId->textContent) ?? static::cleanDoi($pubId->textContent);
        }
        if ($doi === null) {
            $doi = static::extractDoi($ref->textContent);
        }

        $mixed = $xpath->query('descendant::mixed-citation', $ref)->item(0);
        $text = $mixed ? static::normalizeText($mixed->textContent) : '';
        if ($text === '') {
            $text = static::normalizeText($ref->textContent);
        }

        return [$doi, $text];
    }

    protected static function extractDoi(string $text): ?string
    {
        $text = str_replace('\\/', '/', $text);
        if (preg_match('#\b(10\.\d{4,9}/[^\s"<>]+)#i', $text, $matches)) {
            return static::cleanDoi($matches[1]);
        }
        return null;
    }

    protected static function cleanDoi(string $doi): ?string
    {
        $doi = strtolower(trim($doi));
        $doi = preg_replace('#^(https?://)?(dx\.)?doi\.org/|^doi:\s*#', '', $doi);
        $doi = rtrim($doi, '.,;:)]}\'"');
        return $doi === '' ? null : $doi;
    }

    /**
     * Lowercase, without diacritics nor punctuation, collapsed spaces.
     */
    public static function normalizeText(string $text): string
    {
        $text = mb_strtolower($text, 'UTF-8');
        if (class_exists(Normalizer::class)) {
            $decomposed = Normalizer::normalize($text, Normalizer::FORM_D);
            if ($decomposed !== false) {
                $text = preg_replace('/\p{Mn}+/u', '', $decomposed);
            }
        } else {
            $text = (string) iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $text);
        }
        $text = preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text);
        return trim(preg_replace('/\s+/u', ' ', $text));
    }

    protected function removeEmptyRefLists(DOMElement $back): void
    {
        $refLists = (new DOMXPath($back->ownerDocument))->query('descendant::ref-list', $back);
        foreach (array_reverse(iterator_to_array($refLists)) as $refList) {
            /** @var DOMElement $refList */
            $hasRefs = (new DOMXPath($back->ownerDocument))->query('descendant::ref', $refList)->length > 0;
            if (!$hasRefs) {
                $refList->parentNode->removeChild($refList);
            }
        }
    }

    protected function hasElementChildren(DOMElement $element): bool
    {
        foreach ($element->childNodes as $child) {
            if ($child instanceof DOMElement) {
                return true;
            }
        }
        return false;
    }
}

// For backwards compatibility -- expect this to be removed approx. OJS/OMP/OPS 3.6
if (!PKP_STRICT_MODE) {
    class_alias('APP\plugins\generic\docxConverter\classes\PublicationJatsWriter', '\PublicationJatsWriter');
}
