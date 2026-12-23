<?php

/**
 * @file plugins/generic/docxConverter/DocxToJatsPlugin.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University Library
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v2.
 *
 * @brief main class of the DOCX to JATS XML Converter Plugin
 */

namespace APP\plugins\generic\docxConverter;

use APP\core\Application;
use APP\notification\NotificationManager;
use APP\plugins\generic\docxConverter\classes\form\DocxConverterSettingsForm;
use APP\template\TemplateManager;
use PKP\context\Context;
use PKP\core\JSONMessage;
use PKP\facades\Locale;
use PKP\linkAction\LinkAction;
use PKP\linkAction\request\AjaxModal;
use PKP\plugins\GenericPlugin;
use PKP\plugins\Hook;
use PKP\security\Role;

class DocxToJatsPlugin extends GenericPlugin
{
    /** Roles that can run the conversion (same rule as DOCXConverterHandler) */
    public const ALLOWED_ROLES = [Role::ROLE_ID_MANAGER, Role::ROLE_ID_SUB_EDITOR, Role::ROLE_ID_ASSISTANT];

    /**
     * File managers of the OJS 3.5 workflow (Vue) where the action is offered, by workflow stage.
     * Same lists as the OJS 3.4 grids: final drafts and copyedited files (editing), production ready files.
     */
    public const FILE_MANAGER_NAMESPACES = [
        'FINAL_DRAFT_FILES' => WORKFLOW_STAGE_ID_EDITING,
        'COPYEDITED_FILES' => WORKFLOW_STAGE_ID_EDITING,
        'PRODUCTION_READY_FILES' => WORKFLOW_STAGE_ID_PRODUCTION,
    ];

    /**
     * @copydoc Plugin::getDisplayName()
     */
    function getDisplayName(): string
    {
        return __('plugins.generic.docxToJats.displayName');
    }

    /**
     * @copydoc Plugin::getDescription()
     */
    function getDescription(): string
    {
        return __('plugins.generic.docxToJats.description');
    }

    /**
     * @copydoc Plugin::register()
     */
    function register($category, $path, $mainContextId = null): bool
    {
        if (parent::register($category, $path, $mainContextId)) {
            if ($this->getEnabled()) {
                require_once __DIR__ . "/docxToJats/vendor/autoload.php";
                Hook::add('TemplateManager::display', [$this, 'addFileManagerAction']);
                Hook::add('LoadHandler', [$this, 'callbackLoadHandler']);
                $this->_registerTemplateResource();
            }
            return true;
        }
        return false;
    }

    /**
     * Get plugin URL.
     */
    function getPluginUrl($request): string
    {
        return $request->getBaseUrl() . '/' . $this->getPluginPath();
    }

    /**
     * @copydoc Plugin::getActions()
     */
    public function getActions($request, $actionArgs): array
    {
        $actions = parent::getActions($request, $actionArgs);
        if (!$this->getEnabled()) {
            return $actions;
        }

        $router = $request->getRouter();
        $url = $router->url($request, null, null, 'manage', null, ['verb' => 'settings', 'plugin' => $this->getName(), 'category' => 'generic']);
        array_unshift($actions, new LinkAction('settings', new AjaxModal($url, $this->getDisplayName()), __('manager.plugins.settings')));
        return $actions;
    }

    /**
     * @copydoc Plugin::manage()
     */
    public function manage($args, $request): JSONMessage
    {
        if ($request->getUserVar('verb') !== 'settings') {
            return parent::manage($args, $request);
        }

        $context = $request->getContext();
        $contextId = $context ? $context->getId() : 0;
        $form = new DocxConverterSettingsForm($this, $contextId);

        if (!$request->getUserVar('save')) {
            $form->initData();
            return new JSONMessage(true, $form->fetch($request));
        }

        $form->readInputData();
        if (!$form->validate()) {
            return new JSONMessage(true, $form->fetch($request));
        }

        $form->execute();
        $notificationManager = new NotificationManager();
        $notificationManager->createTrivialNotification($request->getUser()?->getId() ?? 0);
        return new JSONMessage(true);
    }

    /**
     * Route docxParser/parse to the conversion handler.
     *
     * OJS 3.5 no longer supports define('HANDLER_CLASS'): the handler instance
     * must be returned through the 4th hook argument.
     */
    public function callbackLoadHandler($hookName, $args): bool
    {
        $page = $args[0];
        $op = $args[1];

        if ($page === 'docxParser' && in_array($op, ['parse', 'detectLanguages'], true)) {
            $args[3] = new DOCXConverterHandler($this);
            return true;
        }
        return false;
    }

    /**
     * Add the "Convert to JATS (language)" actions to the workflow file managers.
     *
     * In OJS 3.5 the workflow files are listed by the Vue FileManager component
     * (the old grids are no longer rendered), so the action is added in JS by
     * extending the fileManager_<namespace> Pinia stores.
     */
    public function addFileManagerAction($hookName, $args): bool
    {
        /** @var TemplateManager $templateMgr */
        $templateMgr = $args[0];
        $request = Application::get()->getRequest();
        $context = $request->getContext();
        $user = $request->getUser();

        if (!$context || !$user || !$user->hasRole(self::ALLOWED_ROLES, $context->getId())) {
            return false;
        }

        $dispatcher = $request->getDispatcher();
        $config = [
            'parseUrl' => $dispatcher->url($request, Application::ROUTE_PAGE, null, 'docxParser', 'parse'),
            'detectUrl' => $dispatcher->url($request, Application::ROUTE_PAGE, null, 'docxParser', 'detectLanguages'),
            'mimetypes' => static::getSupportedMimetypes(),
            'namespaces' => self::FILE_MANAGER_NAMESPACES,
            'languages' => static::getConversionLanguages($context),
            'i18n' => [
                'action' => __('plugins.generic.docxToJats.button.parseDocxLang', ['language' => '{language}']),
                'success' => __('plugins.generic.docxToJats.notification.success', ['language' => '{language}']),
                'error' => __('plugins.generic.docxToJats.notification.error'),
                'replaceTitle' => __('plugins.generic.docxToJats.confirm.replaceTitle'),
                'replaceButton' => __('plugins.generic.docxToJats.confirm.replaceButton'),
                'cancel' => __('common.cancel'),
            ],
        ];

        $templateMgr->addJavaScript(
            'docxConverterConfig',
            'window.pkpDocxConverter = ' . json_encode($config) . ';',
            ['inline' => true, 'contexts' => ['backend'], 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );
        $templateMgr->addJavaScript(
            'docxConverterFileManager',
            // Version from the file date: browsers get the new script as soon as it changes
            $this->getPluginUrl($request) . '/js/fileManagerAction.js?v=' . @filemtime(__DIR__ . '/js/fileManagerAction.js'),
            // After js/build.js (STYLE_SEQUENCE_LATE), which defines pkp.registry
            ['contexts' => ['backend'], 'priority' => TemplateManager::STYLE_SEQUENCE_LAST]
        );

        return false;
    }

    /**
     * Languages offered for the conversion: one per two-letter language of the
     * submission locales of the context, as [{lang, locale, name}].
     */
    public static function getConversionLanguages(Context $context): array
    {
        $toLang = fn ($locale) => strtolower(explode('_', str_replace('-', '_', (string) $locale))[0]);
        $languages = [];
        foreach ($context->getSupportedSubmissionLocaleNames() as $locale => $name) {
            $lang = $toLang($locale);
            if ($lang !== '' && !isset($languages[$lang])) {
                $languages[$lang] = ['lang' => $lang, 'locale' => $locale, 'name' => static::getLanguageName($locale, $name)];
            }
        }
        // Submission files have no locale in OJS 3.5, so the action can not tell the language of the
        // DOCX: offer the journal's default submission language first (the usual main article language)
        $defaultLang = $toLang($context->getData('supportedDefaultSubmissionLocale') ?: $context->getPrimaryLocale());
        uksort($languages, fn ($a, $b) => ($b === $defaultLang) <=> ($a === $defaultLang));
        return array_values($languages);
    }

    /**
     * Name of the language of a locale in the interface language, without the country: the
     * conversion is by language ("portugués", not "portugués (Brasil)"). Language names are
     * written as in the interface language, so in lowercase in Spanish and Portuguese.
     */
    public static function getLanguageName(string $locale, ?string $fallback = null): string
    {
        $name = class_exists(\Locale::class) ? \Locale::getDisplayLanguage($locale, Locale::getLocale()) : '';
        if ($name === '' || $name === $locale || strcasecmp($name, explode('_', $locale)[0]) === 0) {
            return $fallback ?? $locale;
        }
        return $name;
    }

    /**
     * Retrieves the list of allowed workflow stages.
     */
    public function getAllowedWorkflowStages(): array
    {
        return [
            WORKFLOW_STAGE_ID_EDITING,
            WORKFLOW_STAGE_ID_PRODUCTION
        ];
    }

    /**
     * MIME type supported by the plugin for conversion
     */
    public static function getSupportedMimetypes(): array
    {
        return [
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            // OJS identifies Google Docs files exported in DOCX format as having this MIME type
            'application/vnd.openxmlformats-officedocument.wordprocessingml.documentapplication/vnd.openxmlformats-officedocument.wordprocessingml.document'
        ];
    }
}

// For backwards compatibility -- expect this to be removed approx. OJS/OMP/OPS 3.6
if (!PKP_STRICT_MODE) {
    class_alias('APP\plugins\generic\docxConverter\DocxToJatsPlugin', '\DocxToJatsPlugin');
}
