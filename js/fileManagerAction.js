/**
 * @file plugins/generic/docxConverter/js/fileManagerAction.js
 *
 * Copyright (c) 2014-2026 Simon Fraser University Library
 * Copyright (c) 2003-2026 John Willinsky
 * Distributed under the GNU GPL v2.
 *
 * @brief Adds the "Convert to JATS (language)" actions to the OJS 3.5 workflow file managers.
 *
 * OJS 3.5 lists workflow files with the Vue FileManager component, whose state lives in
 * the Pinia stores "fileManager_<namespace>". The actions are added by extending
 * getItemActions() and registering a store function with the same name as each action
 * (the file manager calls store[action.name]({file}) when the action is clicked).
 *
 * The result is saved in the JATS of the publication: the main article for the
 * publication's language, a translation sub-article for any other language.
 */
(function () {
	var cfg = window.pkpDocxConverter;
	if (typeof pkp === 'undefined' || !pkp.registry || !cfg) {
		return;
	}

	var ACTION_PREFIX = 'docxConverterParse_';
	var languages = cfg.languages || [];

	function notify(message, type) {
		if (pkp.eventBus) {
			pkp.eventBus.$emit('notify', message, type);
		}
	}

	function isConvertible(file) {
		return !!file && cfg.mimetypes.indexOf(String(file.mimetype || '').toLowerCase()) !== -1;
	}

	function localeToLang(locale) {
		return String(locale || '').replace('-', '_').split('_')[0].toLowerCase();
	}

	function languageName(lang) {
		for (var i = 0; i < languages.length; i++) {
			if (languages[i].lang === lang) {
				return languages[i].name;
			}
		}
		return lang;
	}

	// Languages with the language of the file first
	function orderedLanguages(file) {
		var fileLang = localeToLang(file && file.locale);
		return languages.slice().sort(function (a, b) {
			return (b.lang === fileLang) - (a.lang === fileLang);
		});
	}

	function post(file, stageId, lang, confirmReplace) {
		var body = new FormData();
		body.append('csrfToken', pkp.currentUser.csrfToken);
		body.append('submissionId', file.submissionId);
		body.append('submissionFileId', file.id);
		body.append('stageId', stageId);
		body.append('lang', lang);
		if (confirmReplace) {
			body.append('confirmReplace', '1');
		}

		return fetch(cfg.parseUrl, {
			method: 'POST',
			body: body,
			credentials: 'same-origin',
			headers: {'X-Requested-With': 'XMLHttpRequest'}
		}).then(function (response) {
			// A server error may not return JSON: fall back to the generic error message
			return response.json().catch(function () { return null; }).then(function (data) {
				if (!response.ok || !data || !data.status) {
					throw new Error((data && typeof data.content === 'string' && data.content) || cfg.i18n.error);
				}
				return data.content || {};
			});
		});
	}

	function convert(file, stageId, lang) {
		return post(file, stageId, lang, false)
			.then(function (result) {
				// The part already exists in the JATS: replace it only if the user confirms
				if (result.confirm) {
					if (!window.confirm(result.message)) {
						return null;
					}
					return post(file, stageId, lang, true);
				}
				return result;
			})
			.then(function (result) {
				if (result) {
					notify(result.message || cfg.i18n.success.replace('{language}', languageName(lang)), 'success');
				}
			})
			.catch(function (error) {
				notify(error && error.message ? error.message : cfg.i18n.error, 'warning');
			});
	}

	Object.keys(cfg.namespaces).forEach(function (namespace) {
		var storeId = 'fileManager_' + namespace;
		var stageId = cfg.namespaces[namespace];

		// 1. Offer one action per language, only for DOCX files
		pkp.registry.storeExtendFn(storeId, 'getItemActions', function (actions, args) {
			var file = args && args.file;
			if (!isConvertible(file)) {
				return actions;
			}
			return actions.concat(orderedLanguages(file).map(function (language) {
				return {
					label: cfg.i18n.action.replace('{language}', language.name),
					name: ACTION_PREFIX + language.lang,
					icon: 'DefaultDocument'
				};
			}));
		});

		// 2. Run the conversion for the language of the action
		pkp.registry.storeExtend(storeId, function (context) {
			var store = context.store;
			languages.forEach(function (language) {
				store[ACTION_PREFIX + language.lang] = function (actionArgs) {
					var file = actionArgs && actionArgs.file;
					if (!isConvertible(file)) {
						return;
					}
					return convert(file, stageId, language.lang);
				};
			});
		});
	});
})();
