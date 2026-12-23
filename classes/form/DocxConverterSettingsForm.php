<?php

/**
 * @file plugins/generic/docxConverter/classes/form/DocxConverterSettingsForm.php
 *
 * Copyright (c) 2014-2026 Simon Fraser University Library
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v3. For full terms see the file docs/COPYING.
 *
 * @class DocxConverterSettingsForm
 *
 * @brief Form for journal managers to modify docxConverter plugin settings (citation style).
 */

namespace APP\plugins\generic\docxConverter\classes\form;

use APP\core\Application;
use APP\plugins\generic\docxConverter\DocxToJatsPlugin;
use APP\template\TemplateManager;
use PKP\form\Form;
use PKP\form\validation\FormValidatorCSRF;
use PKP\form\validation\FormValidatorPost;

class DocxConverterSettingsForm extends Form
{
    /** @var DocxToJatsPlugin */
    public $plugin;

    /** @var int */
    public $contextId;

    /**
     * Constructor
     *
     * @param DocxToJatsPlugin $plugin
     * @param int $contextId
     */
    public function __construct(DocxToJatsPlugin $plugin, int $contextId)
    {
        parent::__construct($plugin->getTemplateResource('settings.tpl'));
        $this->plugin = $plugin;
        $this->contextId = $contextId;

        $this->addCheck(new FormValidatorPost($this));
        $this->addCheck(new FormValidatorCSRF($this));
    }

    /**
     * Initialize form data from plugin settings.
     */
    public function initData(): void
    {
        $contextId = $this->contextId;
        $citationStyle = $this->plugin->getSetting($contextId, 'citationStyle');
        $this->setData('citationStyle', !empty($citationStyle) ? $citationStyle : 'apa');
    }

    /**
     * Assign form data to user-submitted data.
     */
    public function readInputData(): void
    {
        $this->readUserVars(['citationStyle']);
    }

    /**
     * Fetch the form template.
     *
     * @param \APP\core\Request $request
     * @param string|null $template
     * @param bool $display
     * @return string|null
     */
    public function fetch($request, $template = null, $display = false): ?string
    {
        $templateMgr = TemplateManager::getManager($request);
        $templateMgr->assign([
            'pluginName' => $this->plugin->getName(),
            'citationStyle' => $this->getData('citationStyle'),
        ]);

        return parent::fetch($request, $template, $display);
    }

    /**
     * Save plugin settings.
     */
    public function execute(...$functionArgs): void
    {
        $citationStyle = $this->getData('citationStyle');
        if (!in_array($citationStyle, ['apa', 'ieee'], true)) {
            $citationStyle = 'apa';
        }

        $this->plugin->updateSetting($this->contextId, 'citationStyle', $citationStyle, 'string');

        parent::execute(...$functionArgs);
    }
}
