# DOCX to JATS XML Converter Plugin (`docxConverter`)

Plugin genérico para **Open Journal Systems (OJS 3.4+)** que convierte artículos científicos en formato **DOCX** (generados con Microsoft Word, LibreOffice Writer o Google Docs) a **JATS XML**, dejando el manuscrito estructurado y listo para su edición en **Texture** y su publicación multiformato (HTML, PDF, EPUB) mediante **JatsParser**.

El conversor está escrito íntegramente en **PHP puro**, sin requerir servicios externos para la conversión estructural del documento, e incorpora un módulo extensible de parseo automático de referencias bibliográficas (**`citation-parser-ojs`**) con soporte nativo para **APA 7** e **IEEE** y enriquecimiento opcional de metadatos vía **OpenAlex / ROR**.

---

## Tabla de contenidos

1. [Funcionalidad y alcance](#funcionalidad-y-alcance)
2. [Instalación](#instalación)
3. [Configuración y uso en OJS](#configuración-y-uso-en-ojs)
4. [Arquitectura y soporte de estilos de citación (APA 7 e IEEE)](#arquitectura-y-soporte-de-estilos-de-citación-apa-7-e-ieee)
5. [Cómo agregar un nuevo estilo de citación](#cómo-agregar-un-nuevo-estilo-de-citación)
6. [Pruebas](#pruebas)

---

## Funcionalidad y alcance

A partir de un archivo `.docx`, `docxConverter` genera un documento XML conforme al estándar **JATS** combinando el contenido del manuscrito con los metadatos del envío cargados en OJS:

* **Metadatos del artículo (`<front>`):** título, autores, afiliaciones e información editorial recuperada automáticamente desde OJS.
* **Cuerpo del artículo (`<body>`):**
  * Párrafos y texto enriquecido (**negrita**, *cursiva*, <sup>superíndice</sup>, <sub>subíndice</sub>, ~~tachado~~, enlaces externos).
  * Secciones y subsecciones anidadas a partir de estilos de título/encabezado (`Heading 1`, `Heading 2`, etc.).
  * Listas ordenadas y no ordenadas (incluyendo listas anidadas).
  * Tablas con soporte para combinación de celdas (`rowspan` y `colspan`).
  * Imágenes en formato **JPEG** y **PNG**.
* **Referencias bibliográficas (`<back>` / `<ref-list>`):**
  * Detección automática de la sección de referencias y parseo de cada cita en texto plano hacia etiquetas JATS estructuradas (`<element-citation>` + `<mixed-citation>`), según el estilo configurado en la revista (**APA 7** o **IEEE**).
  * Enriquecimiento opcional mediante la API de **OpenAlex** (completado de nombres completos de autores, ISSN, datos bibliográficos por DOI e identificadores **ROR** institucionales).

---

## Instalación

El plugin utiliza submódulos Git (`docxToJats` y `citation-parser-ojs`), por lo que debe clonarse de forma recursiva dentro de `plugins/generic/` en la raíz de OJS:

```bash
cd plugins/generic/
git clone --recurse-submodules <URL_DEL_REPOSITORIO> docxConverter
```

Si ya se clonó sin submódulos, inicializarlos con:

```bash
cd plugins/generic/docxConverter
git submodule update --init --recursive
```

Luego activar el plugin desde OJS:
1. Ir a **Ajustes > Sitio web > Módulos (Plugins) > Módulos instalados**.
2. Buscar **DOCX to JATS XML Converter Plugin** y marcar la casilla para habilitarlo.

---

## Configuración y uso en OJS

### 1. Seleccionar el estilo de citación
Antes de convertir documentos, configurar qué norma bibliográfica utiliza la revista:
1. En **Módulos instalados**, abrir **Ajustes** (*Settings*) del plugin **DOCX to JATS XML Converter**.
2. Elegir entre **APA 7** (valor por defecto) o **IEEE**.
3. Guardar los cambios.

### 2. Convertir un DOCX a JATS XML
1. Ingresar a un envío que se encuentre en etapa de **Edición** (*Copyediting*) o **Producción** (*Production*).
2. En la grilla de archivos, desplegar las opciones del archivo `.docx` y hacer clic en **Convertir a JATS XML** (*Convert to JATS XML*).
3. El plugin procesará el documento y agregará el archivo `.xml` resultante en la misma grilla.

> [!NOTE]
> Para obtener mejores resultados en el cuerpo del artículo, se recomienda usar estilos nativos del procesador de textos (`Título 1`/`Heading 1`, listas nativas, tablas nativas e imágenes JPEG/PNG). Para las referencias, basta con listarlas en texto plano siguiendo la norma seleccionada (**APA 7** o **IEEE**).

---

## Arquitectura y soporte de estilos de citación (APA 7 e IEEE)

El parseo de referencias bibliográficas reside en el submódulo `docxToJats/citation-parser-ojs` y sigue el **patrón de diseño `Strategy`**:

```text
DocxToJatsPlugin (OJS Settings: 'apa' | 'ieee')
  └─> DOCXConverterDocument / Document ($citationStyle)
        └─> ReferencesManager
              └─> Reference($plainText, $citationStyle)
                    ├─> ApaReferenceStrategy   (si $citationStyle === 'apa')
                    └─> IeeeReferenceStrategy  (si $citationStyle === 'ieee')
                          ├─> AuthorAnalyzer
                          ├─> DateAnalyzer
                          ├─> UrlAnalyzer
                          └─> TitleAnalyzer
                    └─> JATSReference -> Printer/* (Journal, Book, Chapter, Confproc, Thesis, Webpage...)
```

Cada estrategia recibe una referencia en texto plano, la descompone mediante analizadores especializados (`Analyzers`) apoyados en expresiones regulares (`Patterns`) y devuelve una estructura normalizada que las clases `Printer/*` transforman en XML JATS válido.

### Soporte para APA 7 (`Strategy/Apa/`)
* **Autoría:** orden `Apellido, Iniciales.` (múltiples autores, `&`/`y`, autores institucionales).
* **Fecha:** pivote `(Año)` o `(Año, mes día)` inmediatamente después de los autores; soporte de `(s. f.)` / `(n. d.)`.
* **Tipos documentales:** artículos de revista (`journal`), libros (`book`), capítulos (`chapter`), congresos (`confproc`), tesis (`thesis`), páginas web (`webpage`), datasets (`dataset`), software (`software`), patentes (`patent`), revistas de divulgación (`magazine`) y periódicos (`newspaper`).
* **Identificadores:** DOIs (`https://doi.org/...`), URLs y fechas de acceso.

### Soporte para IEEE (`Strategy/Ieee/`)
* **Numeración y autoría:** remoción de prefijos `[1]`, `[12]`; orden `Iniciales Apellido` (incluyendo partículas compuestas como `M. d. P. Prado-Brand` o `A. V. dos Santos`, sufijos `Jr.`/`III` sin coma, detección de `et al.` → `<etal/>`, editores primarios `Ed.`/`Eds.` y autores institucionales multilingües → `<collab>`).
* **Fechas:** extracción de año al final de la referencia, meses abreviados/completos en inglés y español (`Feb.`, `Sept.`, `marzo`), rangos de días (`Oct. 5–8`) y aislamiento previo de cláusulas de consulta (`Accessed:` / `Accedido:`) para que no sobrescriban el año de publicación.
* **Identificadores:** DOIs (`doi: 10.xxxx/...` o `https://doi.org/...`), URLs con `[Online]. Available:` / `[En línea]. Disponible en:` (incluyendo reconstrucción de URLs partidas por saltos de línea y normalización de `www.`).
* **Tipos documentales y variantes:**
  * `journal`: título entrecomillado (`"..."`, `“...”`, `«...»`), `vol.`, `no.`, `pp.`, preservación de puntos en abreviaturas (`Opt. Lett.`, `IEEE Photon. J.`) y `Art. no.` → `<elocation-id>`.
  * `confproc`: diferenciación entre actas publicadas (`in Proc. ...` / `in proceedings of ...` → `<source>` + `<conf-name>`) y ponencias inéditas (`presented at ...` → `<conf-name>`), editores de actas, subtítulos de colección, `<conf-loc>`, volumen, edición y páginas.
  * `book` y `chapter`: detección de `Ciudad: Editorial`, edición, volumen, páginas, editores secundarios (`A. Histace, Ed.`, `edited by ...`), traductores (`trans. ...`, `trad. ...` → `person-group-type="translator"`) y `<date-in-citation>` en libros online.
  * `thesis`: soporte multilingüe de grados (`Ph.D. dissertation`, `M.S. thesis`, `Tesis doctoral`, `Thèse de doctorat`, etc.), reportes técnicos (`Tech. Rep.`), separación de departamento/universidad (`<institution>`) y ciudad/país (`<publisher-loc>`), y manejo de tesis antiguas sin título entrecomillado.
  * `webpage`: extracción del sitio contenedora (`<source>`) y conversión de `Accessed:` a `<date-in-citation iso-8601-date="YYYY-MM-DD">`.

---

## Cómo agregar un nuevo estilo de citación

Gracias al patrón `Strategy` y a la resolución dinámica en `citation-parser-ojs/Reference.php`, agregar un nuevo estilo (por ejemplo, `vancouver` o `chicago`) requiere **4 pasos concretos** sin modificar la lógica de APA 7 ni de IEEE:

### Paso 1: Crear la estrategia en `citation-parser-ojs/Strategy/`
`Reference::createStrategy()` normaliza el nombre del estilo con `ucfirst(strtolower($citationStyle))` y busca automáticamente la clase:

```text
docxToJats/citation-parser-ojs/Strategy/{Estilo}/{Estilo}ReferenceStrategy.php
```

Por ejemplo, para el estilo **`vancouver`**:
1. Crear la carpeta `docxToJats/citation-parser-ojs/Strategy/Vancouver/`.
2. Crear `VancouverReferenceStrategy.php` implementando `ReferenceStrategyInterface`:

```php
<?php

require_once __DIR__ . '/../ReferenceStrategyInterface.php';

class VancouverReferenceStrategy implements ReferenceStrategyInterface {
    public function parse(string $plainTextReference): array {
        // Delegar en analizadores propios (Author, Date, Url, Title)
        return [
            'author'     => $authors,      // ['authors' => [...]] o ['institution' => '...']
            'authorType' => $authorType,   // 'person' | 'authors' | 'editor' | 'collab' | null
            'date'       => $dateData,     // ['year' => '...', 'month' => '...', 'day' => '...']
            'dateType'   => $dateType,     // 'year' | 'n.d.' | null
            'url'        => $urlData,      // ['doi' => '...', 'url' => '...']
            'urlType'    => $urlType,      // 'DOI' | 'URL' | null
            'title'      => $titleData,    // ['title' => '...', 'source' => '...', 'volume' => '...', ...]
            'titleType'  => $pubType,      // 'journal' | 'book' | 'chapter' | 'confproc' | 'thesis' | 'webpage' ...
            'type'       => $pubType,
        ];
    }
}
```

3. Se recomienda mantener la misma estructura interna de subcarpetas (`AuthorAnalyzer/`, `DateAnalyzer/`, `TitleAnalyzer/`, `UrlAnalyzer/`) separando la lógica (`*Analyzer.php`) de las expresiones regulares (`*Patterns.php`), siguiendo el ejemplo de `Strategy/Ieee/`.

### Paso 2: Reutilizar o extender los `Printer/*` (opcional)
`JATSReference` instancia automáticamente la clase `Printer` correspondiente a `titleType` (por ejemplo, `journal` → `JournalPrinter`, `confproc` → `ConfprocPrinter`, `book` → `BookPrinter`).
* Si el nuevo estilo utiliza los tipos documentales ya existentes (`journal`, `book`, `chapter`, `confproc`, `thesis`, `webpage`, etc.), **no hace falta crear ningún `Printer` nuevo**; solo asegurarse de poblar las mismas claves en `$titleData`.
* Si se introduce un tipo documental nuevo, crear `Printer/{Tipo}Printer.php` extendiendo `TitlePrinter` e implementando `createXMLElements()`.

### Paso 3: Exponer el nuevo estilo en la configuración de OJS
1. **Plantilla del formulario** ([`templates/settings.tpl`](templates/settings.tpl)):
   Agregar la opción en el grupo `citationStyle`:
   ```smarty
   {fbvElement type="radio" id="citationStyle-vancouver" name="citationStyle" value="vancouver" checked=$citationStyle|compare:"vancouver" label="plugins.generic.docxToJats.settings.style.vancouver"}
   ```
2. **Validación del formulario** ([`classes/form/DocxConverterSettingsForm.php`](classes/form/DocxConverterSettingsForm.php)):
   Agregar el identificador a la lista permitida en `execute()`:
   ```php
   if (!in_array($citationStyle, ['apa', 'ieee', 'vancouver'], true)) {
       $citationStyle = 'apa';
   }
   ```
3. **Traducciones** ([`locale/es/locale.po`](locale/es/locale.po) y [`locale/en/locale.po`](locale/en/locale.po)):
   Agregar la clave `plugins.generic.docxToJats.settings.style.vancouver`.

### Paso 4: Validar con tests
* Agregar una suite de pruebas unitarias y de generación XML en `docxToJats/citation-parser-ojs/tests/` (siguiendo como modelo [`tests/test_ieee_parser.php`](docxToJats/citation-parser-ojs/tests/test_ieee_parser.php)) cubriendo cada tipo documental y sus casos borde.
* Probar el flujo completo en OJS pasando un `.docx` por `docxConverter` y verificando el XML resultante en **Texture** y su renderizado final en **JatsParser**.

---

## Pruebas

Para ejecutar la batería de pruebas del parser de IEEE en consola:

```bash
php docxToJats/citation-parser-ojs/tests/test_ieee_parser.php
```
