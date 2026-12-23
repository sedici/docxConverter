# What a conversion writes

The result is saved in the JATS XML of the latest version of the publication (the *JATS XML* tab in OJS 3.5).

## Main language

The main language is the `xml:lang` of the existing JATS XML or, if there is none, the language of the publication.

- If the publication has no JATS XML, the converted file becomes its JATS XML.
- If it has one, only `/article/body` and `/article/back` are replaced. `front` and the translations are kept.

## Other languages

The conversion is saved after the `back` of the main article as `<sub-article article-type="translation" xml:lang="xx">`.

- A new translation gets a `front-stub` with the title of the publication in that language, if there is one.
- An existing translation keeps its `front-stub`; its `body` and `back` are replaced.
- References that match one of the main article (same DOI or same normalized text) are cited from the main list. Only the others stay in the `back` of the translation.

## In both cases

- If the part to be written already exists, the plugin asks for confirmation.
- A new revision of the same file is uploaded, so the previous one stays in its revision history.
- Ids are unique in the whole file. A repeated id gets the next free number (`fig1` becomes `fig4`) and its citations are updated.
- Images are dependent files of the JATS XML. Those of a translation are prefixed with the language (`en-image1.png`). Images that no `<graphic>` uses any more are removed.

## References

References in plain text are structured by [citation-parser-ojs](https://github.com/sedici/citation-parser-ojs), in the style chosen in the settings of the plugin (APA 7 or IEEE). It looks up their DOI in OpenAlex.

- If OpenAlex does not know the DOI, or its authors do not match, the reference keeps the data taken from its text.
- References that cannot be parsed are kept as text.
- Both cases are reported after the conversion, with the number of each reference. Nothing about them is written in the JATS XML.
- The references heading (*References*, *Referencias*, *Bibliografía*) becomes the `<title>` of the `ref-list`.

OpenAlex limits the free requests per day and IP address. When the limit is reached (HTTP 429), references are not completed.

## Language detection

OJS 3.5 does not store the language of a file, and the one Word stores is that of the spell checker. The plugin reads the first 3000 words of `word/document.xml` and counts frequent words that are specific to Spanish, English or Portuguese, among the submission languages of the journal. A language is accepted with at least 15 matches and three times as many as the next one.

## Metadata

The plugin does not update the article metadata of an existing JATS XML. [XMLMetadataBuilder](https://github.com/sedici/XMLMetadataBuilder) does it whenever the file changes.
