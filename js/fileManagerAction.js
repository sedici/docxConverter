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
 *
 * The language of each DOCX is detected from its text (docxParser/detectLanguages) and only the
 * conversion in that language is offered; every language is offered while the detection is pending
 * or when the language can not be told.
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

	function languageName(lang) {
		for (var i = 0; i < languages.length; i++) {
			if (languages[i].lang === lang) {
				return languages[i].name;
			}
		}
		return lang;
	}

	// Language detected from the text of each DOCX ({submissionFileId: lang|null}). Reactive, so the
	// action menus are updated when the detection arrives.
	var vue = pkp.modules && pkp.modules.vue;
	var detected = vue && vue.reactive ? vue.reactive({}) : {};
	var requested = {};

	function detectLanguages(files, submissionId, stageId) {
		if (!cfg.detectUrl || languages.length < 2) {
			return;
		}
		var ids = files
			.filter(function (file) { return isConvertible(file) && !requested[file.id]; })
			.map(function (file) { return file.id; });
		if (!ids.length) {
			return;
		}
		ids.forEach(function (id) { requested[id] = true; });
		var params = new URLSearchParams({
			submissionId: submissionId,
			stageId: stageId,
			submissionFileIds: ids.join(',')
		});
		fetch(cfg.detectUrl + (cfg.detectUrl.indexOf('?') === -1 ? '?' : '&') + params.toString(), {
			credentials: 'same-origin',
			headers: {'X-Requested-With': 'XMLHttpRequest'}
		})
			.then(function (response) { return response.ok ? response.json() : null; })
			.then(function (data) {
				var result = (data && data.status && data.content) || {};
				ids.forEach(function (id) {
					detected[id] = Object.prototype.hasOwnProperty.call(result, id) ? result[id] : null;
				});
			})
			.catch(function () {
				// Without detection the conversion is offered in every language
				ids.forEach(function (id) { detected[id] = null; });
			});
	}

	// Languages offered for a file: only the detected one; every language while the detection is
	// pending or when it could not tell the language (short or bilingual text, unknown language)
	function offeredLanguages(file) {
		var lang = detected[file.id];
		var match = languages.filter(function (language) { return language.lang === lang; });
		return match.length ? match : languages;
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

	/**
	 * Ask for confirmation with the OJS dialog (same component as the core confirmations).
	 * Resolves true when the user accepts, false when the dialog is cancelled or closed.
	 */
	function confirmDialog(options) {
		var useModal = pkp.modules && pkp.modules.useModal && pkp.modules.useModal.useModal;
		if (!useModal) {
			return Promise.resolve(window.confirm(options.message));
		}
		return new Promise(function (resolve) {
			var answered = false;
			function answer(value, close) {
				answered = true;
				close();
				resolve(value);
			}
			useModal().openDialog({
				name: options.name,
				title: options.title,
				message: options.message,
				modalStyle: options.modalStyle || 'primary',
				actions: [
					{label: options.okLabel, isPrimary: true, callback: function (close) { answer(true, close); }},
					{label: options.cancelLabel, isWarnable: true, callback: function (close) { answer(false, close); }}
				],
				// Closed with the X, Esc or a click outside the dialog
				close: function () {
					if (!answered) {
						resolve(false);
					}
				}
			});
		});
	}

	function convert(file, stageId, lang) {
		return post(file, stageId, lang, false)
			.then(function (result) {
				// The part already exists in the JATS: replace it only if the user confirms
				if (!result.confirm) {
					return result;
				}
				return confirmDialog({
					name: 'docxConverterReplace',
					title: cfg.i18n.replaceTitle,
					message: result.message,
					okLabel: cfg.i18n.replaceButton,
					cancelLabel: cfg.i18n.cancel
				}).then(function (accepted) {
					return accepted ? post(file, stageId, lang, true) : null;
				});
			})
			.then(function (result) {
				if (result) {
					notify(result.message || cfg.i18n.success.replace('{language}', languageName(lang)), 'success');
					// References the citation parser could not fully process (not written into the JATS)
					(result.warnings || []).forEach(function (warning) {
						notify(warning, 'warning');
					});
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
			return actions.concat(offeredLanguages(file).map(function (language) {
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

			// Detect the language of the DOCX files of the list (again when files are added)
			if (vue && vue.watch) {
				vue.watch(
					function () { return store.files; },
					function (files) {
						if (Array.isArray(files) && files.length) {
							detectLanguages(files, files[0].submissionId, stageId);
						}
					},
					{immediate: true}
				);
			}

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
