# DOCX to JATS XML Converter Plugin 
The plugin for OJS 3.1+ that allows to convert articles in DOCX to JATS XML format. The output is compatible with Texture plugin - JATS XML online editor.

> **This branch is for OJS 3.5.** Branches for other versions: `dev-3_4` / `stable-3_4_0` (OJS 3.4) and `dev-3_3` / `stable_3_3_0` (OJS 3.3).

## Requirements (OJS 3.5)
* OJS 3.5
* PHP 8.2 or later, with the `zip`, `dom` and `curl` extensions
* Outgoing internet access to `api.openalex.org`, used by `citation-parser-ojs` to validate and enrich references. OpenAlex applies a free daily request budget per IP address; when it is exhausted (HTTP 429) the conversion still works, but references are not enriched.

DOCX is an archive that complies with Open Office XML format. It is commonly used for creation and editing of text documents, including as an exchange format for scientific articles, mainly between an author and a publisher. The converter is designed to support the output from MS Word, LibreOffice Writer, and Google Docs.    

This plugin is aimed at helping publishers that are using JATS XML as a pivotal format for their publication workflow. The idea behind the converter is to create a basic structure of the document from given DOCX file and then prepare the manuscript for the production by JATS XML online editor, like the Texture plugin. The converter is written in pure PHP and doesn't require any additional external extensions for basic functionality.

## Installation
Clone the repository with its submodules (`docxToJats` and, inside it, `citation-parser-ojs`) into the `plugins/generic` directory of the OJS instance, using the branch for your OJS version:

```
cd plugins/generic
git clone --recurse-submodules -b dev-3_5 https://github.com/sedici/docxConverter.git
```

Then register the plugin version from the OJS root directory with `php lib/pkp/tools/installPluginVersion.php plugins/generic/docxConverter/version.xml` (or install it from the plugin gallery/upload) and activate it: `Settings -> Website -> Plugins -> check enable near DOCX to JATS XML Converter Plugin`.

_Important note:_ as parsing references is not yet supported, the only way to add them is manually with available JATS XML WYSIWYG editor - [Texture Plugin](https://github.com/pkp/texture) for OJS 3.1+. How to use them together: ![](https://e-medjournal.com/suppl/convert.gif)

## Usage
DOCX to JATS XML Converter doesn't require any additional configurations.

In OJS 3.5 the action is in the `⋯` (more actions) menu of each DOCX file, in these file lists of the workflow:

* Copyediting stage: **Draft Files** and **Copyedited**
* Production stage: **Production Ready Files**

Only journal managers, section editors and assistants assigned to the stage can run the conversion.

The menu offers the conversion in the language of the DOCX, e.g. `Convert to JATS (English)`. OJS 3.5 files have no language and the one Word stores is the spell checker's, so the language is **detected from the text**: the plugin reads only the text of the DOCX (`word/document.xml`, not the images), takes its first 3000 words and counts very frequent words that are distinctive of each submission language of the journal (lists for Spanish, English and Portuguese, without words shared between them). A language is detected when it has at least 15 matches and three times the matches of the next one; it takes a few milliseconds per file. When the language can not be told (short or bilingual text, or a language without a word list), the menu offers one action per submission language of the journal, as while the detection is loading.

The result is saved as the **JATS XML of the publication** (the **JATS XML** tab of the publication in OJS 3.5), in the latest version of the publication:

* **Main language** (the `xml:lang` of the existing JATS, or the language of the publication when there is no JATS yet): if the publication has no JATS file yet, the converted XML becomes its JATS file. If it already has one, only `/article/body` and `/article/back` (body and references) are replaced; `front` and the translations are kept.
* **Other language**: the conversion is saved as a translation, `<sub-article article-type="translation" xml:lang="xx">`, after the `back` of the main article (ids `s1`, `s2`...). The main article must be converted first. A new translation gets a minimal `front-stub` with the title of the publication in that language, if there is one; an existing translation keeps its `front-stub` and only its `body` and `back` are replaced. References of the translation that match a reference of the main article (same DOI or same normalized text) are cited from the main reference list; only references without an equivalent stay in the `back` of the sub-article.
* Ids are kept unique in the whole file: an id of the converted part that already exists gets the same prefix and the next free number (`fig1` → `fig4`) and its citations are rewritten.
* If the part (main article or that translation) already exists, the plugin asks for confirmation before replacing it. The JATS file is never deleted and created again: a new revision of the same file is uploaded, so the previous version stays in its revision history.
* Images are added as dependent files of the JATS file. Images of a translation are prefixed with the language (`en-image1.png`). Images that no `<graphic>` uses any more are removed; other dependent files are kept.
* Published or scheduled versions cannot be changed: create a new version of the publication first.
* References in plain text are structured by the citation parser, which checks their DOI in OpenAlex. The diagnostics are never written into the JATS: if OpenAlex does not know the DOI, or its authors do not match, the reference keeps the structure parsed from its text, and references that could not be parsed are kept as text only. Both cases are reported after the conversion with the number of each reference in the list.
* The references heading of the DOCX (`Referencias`, `References`, `Bibliografía`...) becomes the `<title>` of the `ref-list` instead of an empty section of the body.

The plugin does not fill in the article metadata of an existing JATS file: that is left to the JATS metadata plugin (enricher), which updates `front` and the `front-stub` of the translations whenever the JATS file is created or replaced.

If the conversion fails, an error notification is shown: it may mean that an error occurred or that the plugin doesn't support the DOCX file with the specific inner structure. For debugging purposes, when opening a new issue, please specify the PHP error associated with the issue.

![Screenshot from the copyediting stage when plugin is activated (OJS 3.4 and earlier)](https://github.com/Vitaliy-1/docxConverter/blob/main/images/docx_grid.png?raw=true)

## What article elements are supported? 
It is planned that DOCX to JATS XML Converter will support all major features of DOCX. The table below lists elements that are already supported and are planned to be developed in near future. The row `Planned for the 1.0.0 release` means that it's likely to be included in the first stable release, otherwise it's planned to be included later.

| Feature                     | Supported        | Planned for the 1.2.0 release | Notes |
|-----------------------------|------------------|-------------------------------|-------|
|Paragraphs                   |:heavy_check_mark:|                               |All formatted text in the paragraph can be neste, e.g. **bold, _bold + italic_**. |
|**Bold**                     |:heavy_check_mark:|                               |       |
|*Italic*                     |:heavy_check_mark:|                               |       |
|Text <sup>superscript</sup>  |:heavy_check_mark:|                               |       |
|Text <sub>Subscript</sub>    |:heavy_check_mark:|                               |       |
|~~Strikethrough~~            |:heavy_check_mark:|                               |       |
|Lists                        |:heavy_check_mark:|                               |Can be nested |
|List style                   |:heavy_check_mark:|                               |       |
|Headings and sections        |:heavy_check_mark:|                               |Can be nested; OOXML headings are tranformed to the JATS XML sections with title and correspondent level |
|Tables                       |:heavy_check_mark:|                               |       |
|Cells with row- and colspan  |:heavy_check_mark:|                               |       |
|Table caption                |:heavy_check_mark:|                               |       |
|JPEG and PNG Figures         |:heavy_check_mark:|                               |       |
|Figure caption               |:heavy_check_mark:|                               |       |
|Diagrams                     |                  |                               |       |
|Formulas                     |:heavy_check_mark:|                               |Word equations are converted to TeX (`tex-math`); MathType objects are not supported|
|Footnotes and endnotes       |:heavy_check_mark:|                               |Both are listed together at the end of the article|
|Block quotes and epigraphs   |:heavy_check_mark:|                               |By paragraph style: *Quote*, *Intense Quote*, *Cita*…; *Epígrafe de apertura* or *Epigraph* for the epigraph. A last paragraph that starts with a dash is the attribution|
|Alternative text of images   |:heavy_check_mark:|                               |Text generated by Word is ignored|
|Tracked changes              |:heavy_check_mark:|                               |Converted as if they were accepted|
|MS Word citations            |                  |                               |       |
|Raw citations                |:heavy_check_mark:|                               |       |
|Zotero citations             |:heavy_check_mark:|                               |Zotero/Mendeley Plugin for MS Word, Mendeley plugin for LibreOffice Writer (export with MS Word support button)|
|External links               |:heavy_check_mark:|                               |       |
|OOXML metadata               |                  |                               |OOXML contains limited set of metadata and this feature is rarely used by authors|
|Article's metadata from OJS  |:white_check_mark:|                               |Metadata, like authors names, their affiliation, and article title is transfered from OJS; doesn't support abstracts yet|

## Zotero support
The plugin supports Zotero plugin for MS Word. To add structured references install Zotero plugin according to the [instructions](https://www.zotero.org/support/word_processor_plugin_troubleshooting). Please note that Zotero plugin for Libreoffice Writer and Google Docs isn't supported as they don't export bibliography in DOCX(OOXML) format. 

## How to achieve best results?
The best results can be obtained only with articles that are structured. DOCX to JATS Converter Plugin should work with DOCX files produced by Google Docs, MS Word, and LibreOffice Writer. Although, there can be some drawbacks because these formats are not fully intercompatible. DOCX is an archive that contains files that represent document's structure, inserted files and styling in [OOXML format](http://officeopenxml.com/).

### General recommendations

#### Article body

##### Paragraphs
Paragraphs are text chunks separated by line breaks to which different styles can be applied. To be correctly recognized as article paragraphs, the text should have a default style or normal text style depending on the naming conventions used by the text editor.

##### Sections and section titles 
The inner structure of OOXML doesn't recognize article's section as a separate entity. To be recognized correctly section should be delimited by a heading. The Heading in OOXML is a paragraph to which correspondent style is applied - `heading` or `title` depending on the text editor.

##### Lists
According to the OOXML, lists are enumerate entities which consist from one to several items. Each item can have own style similarly to paragraphs, such as `normal text`, `heading`, etc. Enumerate property has higher priority over all styles except `bibliography`, this means that if list has heading property the latter will be ignored by the converter and entity will be recognized only as a list. Nested lists are supported. 

##### Tables
Tables are recognized as separate elements with unique encoding in OOXML. In terms of a structure they are much similar to JATS XML - consist of rows and cells which may span on several rows or columns. Unfortunately table title or caption isn't linked to the table in text editors, this means they are usually encoded as simple paragraphs and cannot be recognized correctly with the plugin. The content of the cell isn't distinguishable from the paragraph; for the sake of simplicity if cell's content has only one paragraph, in the result JATS XML the paragraph tag will be dropped and text content directly appended to the cell. 

##### Formatted text
According to the OOXML, text is represented as runs with specific properties, such as bold, italic, superscript, subscript, underlined and strikethrough all of which are supported by the converter as well as by text editors which allow export in DOCX format. Text runs also contain information about font and it's size - they are not transferred to JATS XML as this format is designed to represent article's structure rather than styling. Text runs inside paragraphs, lists and table cells are handled in the same way by the converter.

##### Figures  
Most of text editors allow to insert images in the text in different formats, starting from JPEG/PNG and ending by data charts imported from other more specialized applications, e.g., LibreOffice Calc of MS Excel. The plugin supports only JPEG and PNG formats and cannot automatically provide conversion from charts to the supported image formats. The step of exporting chart as an image/picture should be done manually before inserting it to the text by the editor.      

#### Metadata

The ability of DOCX/OOXML format to provide metadata to the document is limited by its design and not fully reflect the metadata suitable for scientific article. It's common when using DOCX for writing/editing an article to include metadata, e.g., title, authors and their affiliations, funding, authors contribution, as a simple text at the start or the end of the document. This makes it impossible to parse metadata relying only on document's structure, this means that the plugin will recognize those elements as one of the element of article's body described above. 

The plugin is able to retrieve metadata from OJS, in particular from the submission, to which DOCX file is attached. Metadata is written inside JATS XML `front` tag automatically.

#### References

Bibliography according to OOXML specifications in most simple way is defined as a paragraph to which `Bibliography` style is applied; the style name may be different depending on an application or language pack. All content of such paragraphs is parsed and saved as a mixed citation in the article's back part. Currently, the plugin isn't able to recognize structural elements of the elements, e.g., title, year of the publication, authors' family and given name, etc.; it's saved as unstructurized text chunk. 

There are more advanced tools that allow to import/save references preserving their structure. DOCX Converter support [Zotero plugin for MS Word](https://www.zotero.org/support/word_processor_plugin_usage), which allows to include in the document citations found on the web.       

### Google Docs 
The link to the general example: [google document](https://docs.google.com/document/d/1O3m27j1UgQ6YXPZCBZ9pR-j5xHQ6byOuo7-WngfY-p8/edit?usp=sharing).
When working with Google Docs it should be kept in mind that it doesn't support citations, reference list, figure and table caption. General recommendations:
* _Sections and Headings._ To distinguish sections of scientific articles built-in headings can be used. Headings level represents the level of the section, thus they can be nested. Start a new line, choose a text style from a dropdown menu in the left upper corner: heading 1, heading 2 or another level. By default the text style is normal text. Guideline on Youtube: https://www.youtube.com/watch?v=q58KRXwg93E. Note: there is no need to create table of content.
* _Formatted text._ Bold, italic, and other text formatting is fully supported. The correspondent menu items are situated at the center position of the toolbar.
* _Tables and figures._ Tables and figures can be attached using `insert` button on the left-top side of the toolbar. Cells merging is supported. Unfortunately, caption are not supported by the Google Docs. How to create a table: https://www.youtube.com/watch?v=5HkarJaViQU; how to insert an image: https://www.youtube.com/watch?v=5Eh5WmTJ6qo
* _Lists._ Lists can be inserted using the items on a toolbar that are positioned to the right from formatted text options. Nested lists are supported, to change the level of the list item press `tab` (level down) or `shift + tab` (level up) keyboard buttons while the cursor is on the needed list item. How to manage lists: https://www.youtube.com/watch?v=g2UhdpozSdQ
* _Export as DOCX._ `File -> Download as -> Microsoft Word (.docx)`
* _Upload to OJS._ Upload the produced file to the Copyediting or Production stage; the `Convert to JATS (language)` actions will appear in the `⋯` menu of the file.
### LibreOffice Writer & Microsoft Word
The interface of the document editing window of LibreOffice Writer and MS Word are similar to described above. Styles that are applied to the paragraphs also can be found on the toolbar, as well as options for the text formatting, inserting lists and images. Bibliography style by default isn't available in the correspondent dropdown menu, instead it's listed in the advanced styles settings. If own style is created, the plugin will treat it as a style from which it was inherited.

To save a document in DOCX format in LibreOffice Writer: `File -> Save as -> Microsoft Word 2007-2013 XML (.docx)`. For MS Word DOCX is a default format. 

## Troubleshooting
For proposals and bugs tracking please open an issue on the [converter's page](https://github.com/Vitaliy-1/docxToJats/issues). 
