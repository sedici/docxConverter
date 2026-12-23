# DOCX to JATS XML Converter

OJS plugin that converts the DOCX file of a submission to JATS XML and saves it as the JATS XML of the publication, ready to be edited with [Texture](https://github.com/sedici/texture).

This is the SEDICI fork of [Vitaliy-1/docxConverter](https://github.com/Vitaliy-1/docxConverter).

## Compatibility

| OJS | Branch |
|---|---|
| 3.5 | `migrate-to-3-5` |
| 3.4 | `stable-3_4_0` |
| 3.3 | `stable_3_3_0` |

The rest of this document describes the OJS 3.5 version.

## Requirements

- OJS 3.5 and PHP 8.2 or later, with the `zip`, `dom` and `curl` extensions.
- Outgoing access to `api.openalex.org`, used to check and complete references. Without it the conversion still works, but references are built only from their text.

## Installation

From the OJS root directory:

```bash
git clone --recurse-submodules -b migrate-to-3-5 https://github.com/sedici/docxConverter.git plugins/generic/docxConverter
php lib/pkp/tools/installPluginVersion.php plugins/generic/docxConverter/version.xml
```

Then enable **DOCX to JATS XML Converter Plugin** in *Settings > Website > Plugins*. In its *Settings*, choose the style of the references of the journal: APA 7 (by default) or IEEE.

## Usage

1. Upload the DOCX to *Draft Files* or *Copyedited* (Copyediting stage), or to *Production Ready Files* (Production stage).
2. Open the `⋯` menu of the file and choose **Convert to JATS**. The language is detected from the text; if it cannot be determined, the menu offers one action per submission language.
3. Open the *JATS XML* tab of the publication to see the result.

Journal managers, section editors and assistants assigned to the stage can convert files. Published or scheduled versions cannot be changed: create a new version first.

Converting a file in another language adds it as a translation (`<sub-article>`) of the same JATS XML, so convert the main language first. See [docs/conversion.md](docs/conversion.md) for what is replaced and what is kept when a file is converted again.

## Supported content

| Content | Notes |
|---|---|
| Headings, paragraphs, lists | Nested sections and lists |
| Bold, italic, superscript, subscript, strikethrough | |
| Tables | Merged cells; caption with the *Caption* style |
| JPEG and PNG images | Caption with the *Caption* style; alternative text |
| Equations | Word equations, converted to TeX |
| Footnotes and endnotes | Listed together at the end of the article |
| Block quotes and epigraphs | Recognized by paragraph style |
| References | Paragraphs with the *Bibliography* style, in APA 7 or IEEE; citations made with Zotero, Mendeley or Word |
| Tracked changes | Converted as if they were accepted |

How each element has to be formatted in the word processor is explained in [docs/preparing-docx.md](docs/preparing-docx.md).

### Known limitations

- MathType equations are lost, without a warning. Rewrite them with the Word equation editor before converting.
- Charts and diagrams are not converted. Insert them as images.
- The page number and the prefix of a citation ("see", "p. 15") are not kept, only its link to the reference.
- Citations typed by hand stay as text. Link them in Texture.
- Only plain-text references in the style chosen in the settings (APA 7 or IEEE) are split into fields. Those in other styles may be kept as text. See [docs/citation-styles.md](docs/citation-styles.md).

## Part of SUMARC

[SUMARC](https://portalderevistas.unlp.edu.ar/sumarc) is the set of OJS plugins that [PREBI-SEDICI](https://prebi-sedici.unlp.edu.ar/) (Universidad Nacional de La Plata) uses to publish articles from a single JATS XML file. In OJS 3.5 that file is the JATS XML of the publication, and every plugin reads or writes it.

| Plugin | Role |
|---|---|
| **docxConverter** (this repository) | Converts the DOCX of a submission to JATS XML |
| [texture](https://github.com/sedici/texture) | Edits the JATS XML in the browser |
| [XMLMetadataBuilder](https://github.com/sedici/XMLMetadataBuilder) | Writes the OJS metadata into the JATS XML |
| [JATSParserPlugin](https://github.com/sedici/JATSParserPlugin) | Produces the HTML, PDF and EPUB versions |
| scieloAdapter | Exports packages for SciELO (repository not public) |

## Support

Report problems in the [issue tracker](https://github.com/sedici/docxConverter/issues). Include the OJS and PHP versions, the PHP error and, if possible, a DOCX that reproduces the problem.

## Credits and license

Created by Vitaliy Bezsheiko. The OJS 3.5 version and later changes are maintained by PREBI-SEDICI, Universidad Nacional de La Plata.

Distributed under the GNU GPL v2. See [LICENSE](LICENSE).
