# Preparing a DOCX

The converter reads the structure of the document, not its appearance: a line in large bold type is a paragraph, not a heading. Use the styles of the word processor. Custom styles are treated as the style they are based on.

| Element | How to format it |
|---|---|
| Section titles | *Heading 1*, *Heading 2* and so on. The level gives the nesting of the sections |
| Body text | The default paragraph style |
| Lists | The list buttons of the toolbar. A list item with a heading style is still a list item |
| Tables | Tables of the word processor, not images or tabs. Merged cells are kept |
| Table and figure captions | The *Caption* style, in the paragraph next to the table or figure |
| Images | JPEG or PNG. Export charts and diagrams as images first |
| Alternative text | The alternative text field of the image. The text Word generates by itself is ignored |
| Equations | The Word equation editor. MathType equations are lost |
| Notes | The footnotes or endnotes of the word processor |
| Block quotes | The *Quote* or *Intense Quote* style (*Cita*, *Cita destacada*) |
| Epigraph | A paragraph style named *Epígrafe de apertura* or *Epigraph* |
| Attribution of a quote or epigraph | A last paragraph that starts with a dash: `— Author, Work` |
| References | One paragraph per reference, with the *Bibliography* style |

Fonts, sizes and colours are not transferred: JATS XML describes the structure of the article.

Title, authors and affiliations written at the start of the document are converted as body text. Remove them: the metadata comes from OJS.

## Tracked changes

Pending changes are converted as if they were accepted: inserted text is kept and deleted text is dropped. Review them before converting if some should be rejected.

## Zotero and Mendeley

Citations inserted in Microsoft Word with the Zotero or Mendeley plugin keep their structure. So do those of Mendeley in LibreOffice Writer when the document is exported with *Export with MS Word support*. Zotero citations from LibreOffice Writer and Google Docs are not included in the DOCX.

## Google Docs and LibreOffice

- Google Docs has no caption, bibliography or quote styles. Download the document as DOCX (*File > Download > Microsoft Word*), then apply those styles in Word or LibreOffice.
- In LibreOffice Writer use *File > Save As* with the *Word 2007-365 (.docx)* format.
