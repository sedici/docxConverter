<?php

/**
 * @file plugins/generic/docxConverter/DOCXConverterHandler.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University Library
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v2.
 *
 * @brief handler for the grid's conversion
 */

namespace APP\plugins\generic\docxConverter;

use APP\core\Request;
use APP\facades\Repo;
use APP\handler\Handler;
use APP\plugins\generic\docxConverter\classes\DOCXConverterDocument;
use APP\plugins\generic\docxConverter\classes\DocxLanguageDetector;
use APP\plugins\generic\docxConverter\classes\PublicationJatsWriter;
use APP\publication\Publication;
use APP\submission\Submission;
use docx2jats\DOCXArchive;
use PKP\context\Context;
use PKP\core\JSONMessage;
use PKP\db\DAORegistry;
use PKP\facades\Locale;
use PKP\file\PrivateFileManager;
use PKP\security\authorization\WorkflowStageAccessPolicy;
use PKP\security\Role;
use PKP\submissionFile\SubmissionFile;
use Throwable;

class DOCXConverterHandler extends Handler
{
    /**
     * @copydoc PKPHandler::_isBackendPage
     */
    var $_isBackendPage = true;

    public function __construct(protected ?DocxToJatsPlugin $plugin = null)
    {
        parent::__construct();
        $this->addRoleAssignment(
            [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT],
            ['parse', 'detectLanguages']
        );
    }

    /**
     * @copydoc PKPHandler::authorize()
     */
    function authorize($request, &$args, $roleAssignments): bool
    {
        $this->addPolicy(new WorkflowStageAccessPolicy($request, $args, $roleAssignments, 'submissionId', (int)$request->getUserVar('stageId')));
        return parent::authorize($request, $args, $roleAssignments);
    }

    /**
     * Language of the text of DOCX files of the submission, to offer only the conversion in that language.
     *
     * Request: submissionId, stageId and submissionFileIds (comma separated). Response: {fileId: lang},
     * where lang is a two-letter code among the submission languages of the journal, or null when the
     * language could not be told (the conversion is then offered in every language).
     */
    public function detectLanguages(array $args, Request $request): JSONMessage
    {
        $submissionId = (int)$request->getUserVar('submissionId');
        $fileIds = array_slice(array_unique(array_filter(array_map(
            'intval',
            explode(',', (string)$request->getUserVar('submissionFileIds'))
        ))), 0, 50);

        $languages = array_column(DocxToJatsPlugin::getConversionLanguages($request->getContext()), 'lang');
        $basePath = (new PrivateFileManager())->getBasePath();
        $result = [];
        foreach ($fileIds as $fileId) {
            $submissionFile = Repo::submissionFile()->get($fileId, $submissionId);
            if (!$submissionFile || !in_array($submissionFile->getData('mimetype'), DocxToJatsPlugin::getSupportedMimetypes())) {
                continue;
            }
            $result[$fileId] = DocxLanguageDetector::detect($basePath . '/' . $submissionFile->getData('path'), $languages)['lang'];
        }
        // Keyed by file id (never 0): encoded as a JSON object
        return new JSONMessage(true, $result);
    }

    /**
     * Convert a DOCX file of the submission and save the result in the JATS of the
     * working publication: as the main article (lang empty or equal to the
     * publication's language) or as the translation sub-article of `lang`.
     *
     * Replacing an existing part requires `confirmReplace=1`; without it, the
     * response asks for confirmation before converting.
     */
    public function parse(array $args, Request $request): JSONMessage
    {
        if (!$request->isPost() || !$request->checkCSRF()) {
            return new JSONMessage(false, __('form.csrfInvalid'));
        }

        $submissionId = (int)$request->getUserVar('submissionId');
        $submissionFileId = (int)$request->getUserVar('submissionFileId');
        $submissionFile = Repo::submissionFile()->get($submissionFileId, $submissionId);
        if (!$submissionFile || !in_array($submissionFile->getData('mimetype'), DocxToJatsPlugin::getSupportedMimetypes())) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.invalidFile'));
        }

        $submission = Repo::submission()->get($submissionId);
        $context = $request->getContext();
        $publication = $submission?->getLatestPublication();
        if (!$publication || !$context || (int) $submission->getData('contextId') !== (int) $context->getId()) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.invalidFile'));
        }

        // Published or scheduled versions are read only: a new version must be created
        if (in_array($publication->getData('status'), [Submission::STATUS_PUBLISHED, Submission::STATUS_SCHEDULED])) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.publicationLocked'));
        }

        /** @var \PKP\submission\GenreDAO $genreDao */
        $genreDao = DAORegistry::getDAO('GenreDAO');
        $genres = $genreDao->getEnabledByContextId($context->getId())->toArray();
        $jatsFile = Repo::jats()->getJatsFile($publication->getId(), $submissionId, $genres);
        $hasJats = !$jatsFile->isDefaultContent && $jatsFile->submissionFile;

        if ($hasJats && !is_string($jatsFile->jatsContent)) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.invalidJats'));
        }

        // Main language: the one written in the existing JATS (<article xml:lang>), so that changing the
        // submission language after converting does not swap the main article and the translations.
        // Without a JATS (or without xml:lang) it is the language of the publication.
        $mainLocale = $publication->getData('locale') ?: $submission->getData('locale');
        $mainLang = PublicationJatsWriter::localeToLang((string) $mainLocale);
        $jatsLang = $hasJats ? PublicationJatsWriter::mainLangOf($jatsFile->jatsContent) : '';
        if ($jatsLang !== '' && $jatsLang !== $mainLang) {
            $mainLang = $jatsLang;
            $mainLocale = $this->getLocaleForLang($jatsLang, $publication, $context) ?: $mainLocale;
        }

        $lang = strtolower(trim((string) $request->getUserVar('lang')));
        if ($lang !== '' && !preg_match('/^[a-z]{2}$/', $lang)) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.invalidLanguage'));
        }
        $isMain = $lang === '' || $lang === $mainLang;
        $lang = $isMain ? $mainLang : $lang;
        $locale = $isMain ? $mainLocale : $this->getLocaleForLang($lang, $publication, $context);
        if (!$locale) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.invalidLanguage'));
        }
        $languageName = $this->getLanguageName($locale, $context);

        try {
            $writer = new PublicationJatsWriter($hasJats ? $jatsFile->jatsContent : null, $mainLang);
        } catch (Throwable $e) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.invalidJats'));
        }

        if (!$isMain && !$hasJats) {
            return new JSONMessage(false, __('plugins.generic.docxToJats.error.mainJatsRequired', [
                'language' => $this->getLanguageName($mainLocale, $context),
            ]));
        }

        $partExists = $isMain ? $hasJats : $writer->hasTranslation($lang);
        if ($partExists && !$request->getUserVar('confirmReplace')) {
            return new JSONMessage(true, [
                'confirm' => true,
                'message' => __(
                    $isMain ? 'plugins.generic.docxToJats.confirm.replaceMain' : 'plugins.generic.docxToJats.confirm.replaceTranslation',
                    ['language' => $languageName]
                ),
            ]);
        }

        try {
            $fileManager = new PrivateFileManager();
            $docxArchive = new DOCXArchive($fileManager->getBasePath() . '/' . $submissionFile->getData('path'));
            $citationStyle = $this->plugin?->getSetting($context->getId(), 'citationStyle') ?: 'apa';
            $converted = new DOCXConverterDocument($docxArchive, $citationStyle);
            $converted->setDocumentMeta($request, $submission, $publication, $mainLocale);

            if ($isMain) {
                $writer->replaceMain($converted);
            } else {
                $title = trim(htmlspecialchars_decode(strip_tags((string) $publication->getData('title', $locale))));
                $writer->upsertTranslation($converted, $lang, $title !== '' ? $title : null);
            }

            $warnings = $this->describeReferenceNotices($converted->getReferenceNotices());

            $jatsSubmissionFile = $this->saveJats($writer, $jatsFile->submissionFile, $submissionFile, $submission, $publication->getId());
            $writer->syncImages($jatsSubmissionFile, $submission, $context, $docxArchive->getMediaFilesContent());
        } catch (Throwable $e) {
            error_log('docxConverter: ' . $e);
            return new JSONMessage(false, __('plugins.generic.docxToJats.notification.error'));
        }

        return new JSONMessage(true, [
            'submissionId' => $submissionId,
            'publicationId' => $publication->getId(),
            'submissionFileId' => $jatsSubmissionFile->getId(),
            'lang' => $lang,
            'isMain' => $isMain,
            'created' => !$hasJats,
            'message' => __('plugins.generic.docxToJats.notification.success', ['language' => $languageName]),
            'warnings' => $warnings,
        ]);
    }

    /**
     * Messages for the user about the references that the citation parser could not fully
     * process. They are reported here and never written into the JATS.
     *
     * @param array $notices see \docx2jats\jats\Document::getReferenceNotices()
     *
     * @return string[]
     */
    protected function describeReferenceNotices(array $notices): array
    {
        $groups = ['doiNotFound' => [], 'authors' => [], 'unparsed' => []];
        foreach ($notices as $notice) {
            $number = (string) ($notice['position'] ?? $notice['id']);
            $codes = array_column($notice['warnings'] ?? [], 'code');
            if (($notice['errors'] ?? '') !== '') {
                $groups['unparsed'][$number] = $number;
            } elseif (in_array('doiNotFound', $codes, true)) {
                $groups['doiNotFound'][$number] = $number;
            } elseif (!empty($codes)) {
                $groups['authors'][$number] = $number;
            }
        }

        $messages = [];
        foreach ($groups as $group => $numbers) {
            if (!empty($numbers)) {
                $messages[] = __('plugins.generic.docxToJats.references.' . $group, ['numbers' => implode(', ', $numbers)]);
            }
        }
        return $messages;
    }

    /**
     * Save the XML as the publication's JATS: create the file if there is none,
     * otherwise upload a new revision of the same submission file.
     */
    protected function saveJats(PublicationJatsWriter $writer, ?SubmissionFile $jatsSubmissionFile, SubmissionFile $docxFile, Submission $submission, int $publicationId): SubmissionFile
    {
        $tmpFile = tempnam(sys_get_temp_dir(), 'docxConverter');
        file_put_contents($tmpFile, $writer->saveXML());

        try {
            if ($jatsSubmissionFile) {
                // Keep the submission file (id, dependent files, revisions history)
                $submissionDir = Repo::submissionFile()->getSubmissionDir($submission->getData('contextId'), $submission->getId());
                $fileId = app()->get('file')->add($tmpFile, $submissionDir . '/' . uniqid() . '.xml');
                Repo::submissionFile()->edit($jatsSubmissionFile, ['fileId' => $fileId]);
                return Repo::submissionFile()->get($jatsSubmissionFile->getId());
            }

            $name = pathinfo((string) $docxFile->getLocalizedData('name'), PATHINFO_FILENAME);
            $jatsFile = Repo::jats()->addJatsFile(
                $tmpFile,
                ($name !== '' ? $name : 'jats-' . $publicationId) . '.xml',
                $publicationId,
                $submission->getId(),
                SubmissionFile::SUBMISSION_FILE_JATS,
                ['genreId' => $docxFile->getData('genreId')]
            );
            if (!$jatsFile->submissionFile) {
                throw new \Exception('The JATS file could not be created');
            }
            return $jatsFile->submissionFile;
        } finally {
            if (file_exists($tmpFile)) {
                unlink($tmpFile);
            }
        }
    }

    /**
     * First locale of the publication or the context whose language is $lang.
     */
    protected function getLocaleForLang(string $lang, Publication $publication, Context $context): ?string
    {
        $locales = array_merge(
            [(string) $publication->getData('locale')],
            array_keys(array_filter((array) $publication->getData('title'))),
            (array) $context->getSupportedSubmissionLocales()
        );
        foreach ($locales as $locale) {
            if ($locale !== '' && PublicationJatsWriter::localeToLang($locale) === $lang) {
                return $locale;
            }
        }
        return null;
    }

    protected function getLanguageName(string $locale, Context $context): string
    {
        $names = $context->getSupportedSubmissionLocaleNames();
        return DocxToJatsPlugin::getLanguageName(
            $locale,
            $names[$locale] ?? Locale::getSubmissionLocaleDisplayNames([$locale])[$locale] ?? $locale
        );
    }
}

// For backwards compatibility -- expect this to be removed approx. OJS/OMP/OPS 3.6
if (!PKP_STRICT_MODE) {
    class_alias('APP\plugins\generic\docxConverter\DOCXConverterHandler', '\DOCXConverterHandler');
}
