# Styles of the references

References typed as text are split into fields according to the style chosen in the settings of the plugin: APA 7 (by default) or IEEE. Citations made with Zotero, Mendeley or Word already carry their data and do not depend on it.

The work is done by [citation-parser-ojs](https://github.com/sedici/citation-parser-ojs), with one strategy per style. `Reference` loads `Strategy/{Style}/{Style}ReferenceStrategy.php`; if there is none, it uses APA. The classes in `Printer/` write the JATS XML of each type of work and are shared by all the styles.

## IEEE

| Element | Recognized |
|---|---|
| Authors | `[1]` at the start, initials before the surname, `et al.`, editors, institutions |
| Dates | Year at the end, months in English and Spanish, date of access (`Accessed:`, `Accedido:`) |
| Identifiers | `doi:`, `[Online]. Available:`, `[En línea]. Disponible en:` |
| Types | Journal articles, conference papers, books, chapters, theses and web pages |

## Adding a style

1. In citation-parser-ojs, create `Strategy/{Style}/{Style}ReferenceStrategy.php`, which implements `ReferenceStrategyInterface`. Use `Strategy/Ieee` as a model.
2. Fill the same keys as the other strategies, so that the existing printers work. A new type of work needs its own class in `Printer/`.
3. Add the option to `templates/settings.tpl`, to the list in `classes/form/DocxConverterSettingsForm.php` and to the locale files.
4. Add tests like `tests/test_ieee_parser.php`.
