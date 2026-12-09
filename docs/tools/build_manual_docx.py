# -*- coding: utf-8 -*-
"""Build the Word version of the Spanish user manual in OPS/PAHO institutional style.

Developed with the assistance of AI.

Reads docs/es/manual-usuario.md and writes docs/es/manual-usuario.docx: Arial 11, blue
headings (#0066CC and #003366), cover page, automatic table of contents (levels 1 and 2),
tables with a dark blue header row, screenshots with their caption. The style rules follow the
paho-institutional-docx skill (docgen.py); this script adds the Markdown elements the manual
uses that the skill's declarative mode does not: images, lists, code blocks, level 3 headings
and inline bold or code.

Usage (python-docx and Pillow required):
    python3 docs/tools/build_manual_docx.py [manual.md] [salida.docx]

Fails with SystemExit when an image is missing or when the style audit finds an em dash, an
en dash or a double space in the generated document.
"""
import io
import re
import sys
from pathlib import Path

from docx import Document
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor
from PIL import Image

FONT = "Arial"
CODE_FONT = "Courier New"
BLUE = "0066CC"
DARK_BLUE = "003366"
SUBTITLE = "333333"
GRAY = "666666"
CODE_FILL = "F2F2F2"
NBSP = " "

# Printable area of a letter page with 1 inch margins, minus room for the caption.
MAX_IMAGE_WIDTH_IN = 6.5
MAX_IMAGE_HEIGHT_IN = 8.0
# Screenshots are re-encoded so the .docx stays small; 1400 px keeps UI text readable at 6.5 in.
MAX_IMAGE_PX = 1400
JPEG_QUALITY = 85

DOCS_DIR = Path(__file__).resolve().parent.parent
COVER = {
    "title1": "PAIO INTEROPERABILIDAD DOR",
    "title2": "Manual de usuario e instalación",
    "subtitle": "Módulo de OpenEMR para la plataforma nacional de interoperabilidad de República Dominicana",
    "meta": [
        "Programa de Cooperación Técnica en Telesalud | OPS/OMS",
        "Guía FHIR de República Dominicana 0.2.2 | OpenEMR 8.3.0",
        "Versión del módulo 0.1.8 | Diciembre de 2026",
    ],
    "header": "PAIO Interoperabilidad DOR | Manual de usuario e instalación",
    "footer": "OPS/OMS | PAIO | Diciembre de 2026",
}


def clean_text(text):
    """Apply the house writing rules 1 and 2: no em or en dashes, no double spaces."""
    text = text.replace("—", "-").replace("–", "-")
    return re.sub(r" {2,}", " ", text)


def force_font(style, font):
    rpr = style.element.get_or_add_rPr()
    rfonts = rpr.find(qn("w:rFonts"))
    if rfonts is None:
        rfonts = OxmlElement("w:rFonts")
        rpr.append(rfonts)
    for attr in ("w:ascii", "w:hAnsi", "w:cs", "w:eastAsia"):
        rfonts.set(qn(attr), font)


def config_heading(doc, name, size_pt, color):
    style = doc.styles[name]
    style.font.name = FONT
    style.font.bold = True
    style.font.size = Pt(size_pt)
    style.font.color.rgb = RGBColor.from_string(color)
    force_font(style, FONT)


def set_header_footer(container, text):
    paragraph = container.paragraphs[0]
    run = paragraph.add_run(clean_text(text))
    run.font.name = FONT
    run.font.size = Pt(9)
    run.font.color.rgb = RGBColor.from_string(GRAY)


def new_document():
    doc = Document()
    normal = doc.styles["Normal"]
    normal.font.name = FONT
    normal.font.size = Pt(11)
    force_font(normal, FONT)
    config_heading(doc, "Heading 1", 16, BLUE)
    config_heading(doc, "Heading 2", 13, DARK_BLUE)
    config_heading(doc, "Heading 3", 11, DARK_BLUE)
    for section in doc.sections:
        section.page_width, section.page_height = Inches(8.5), Inches(11)
        section.top_margin = section.bottom_margin = Inches(1)
        section.left_margin = section.right_margin = Inches(1)
    set_header_footer(doc.sections[0].header, COVER["header"])
    set_header_footer(doc.sections[0].footer, COVER["footer"])
    settings = doc.settings.element
    if settings.find(qn("w:updateFields")) is None:
        update = OxmlElement("w:updateFields")
        update.set(qn("w:val"), "true")
        settings.append(update)
    return doc


def centered(doc, text, size, bold, color):
    paragraph = doc.add_paragraph()
    paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = paragraph.add_run(clean_text(text))
    run.font.name = FONT
    run.font.size = Pt(size)
    run.font.bold = bold
    run.font.color.rgb = RGBColor.from_string(color)


def add_cover_and_toc(doc):
    for _ in range(6):
        doc.add_paragraph()
    centered(doc, COVER["title1"], 24, True, BLUE)
    centered(doc, COVER["title2"], 32, True, DARK_BLUE)
    centered(doc, COVER["subtitle"], 14, False, SUBTITLE)
    doc.add_paragraph()
    for line in COVER["meta"]:
        centered(doc, line, 11, False, GRAY)
    doc.add_page_break()
    title = doc.add_paragraph().add_run("Tabla de contenido")
    title.font.name = FONT
    title.font.size = Pt(16)
    title.font.bold = True
    title.font.color.rgb = RGBColor.from_string(BLUE)
    run = doc.add_paragraph().add_run()
    parts = [("w:fldChar", {"w:fldCharType": "begin"}), ("w:instrText", None),
             ("w:fldChar", {"w:fldCharType": "separate"}), ("w:t", None),
             ("w:fldChar", {"w:fldCharType": "end"})]
    for tag, attrs in parts:
        element = OxmlElement(tag)
        for key, value in (attrs or {}).items():
            element.set(qn(key), value)
        if tag == "w:instrText":
            element.set(qn("xml:space"), "preserve")
            element.text = 'TOC \\o "1-2" \\h \\z \\u'
        if tag == "w:t":
            element.text = "Actualice la tabla de contenido (F9)."
        run._r.append(element)
    doc.add_page_break()


INLINE = re.compile(r"(\*\*[^*]+\*\*|`[^`]+`|\[[^\]]+\]\([^)]+\))")


def add_inline(paragraph, text, size=None, bold_all=False, white=False):
    """Write text with **bold**, `code` and [link](url) into paragraph runs."""
    for piece in INLINE.split(clean_text(text)):
        if not piece:
            continue
        bold, font = bold_all, FONT
        if piece.startswith("**") and piece.endswith("**"):
            piece, bold = piece[2:-2], True
        elif piece.startswith("`") and piece.endswith("`"):
            piece, font = piece[1:-1], CODE_FONT
        elif piece.startswith("["):
            label, url = re.match(r"\[([^\]]+)\]\(([^)]+)\)", piece).groups()
            piece = label if label == url else f"{label} ({url})"
        run = paragraph.add_run(piece)
        run.font.name = font
        run.font.bold = bold
        if size:
            run.font.size = Pt(size)
        if white:
            run.font.color.rgb = RGBColor.from_string("FFFFFF")


def shade(cell_or_par_pr, color):
    shading = OxmlElement("w:shd")
    shading.set(qn("w:val"), "clear")
    shading.set(qn("w:fill"), color)
    cell_or_par_pr.append(shading)


def add_table(doc, header, rows):
    table = doc.add_table(rows=1, cols=len(header))
    borders = OxmlElement("w:tblBorders")
    for edge in ("top", "left", "bottom", "right", "insideH", "insideV"):
        line = OxmlElement("w:" + edge)
        for key, value in (("w:val", "single"), ("w:sz", "4"), ("w:space", "0"), ("w:color", "BFBFBF")):
            line.set(qn(key), value)
        borders.append(line)
    table._tbl.tblPr.append(borders)
    for col, text in enumerate(header):
        cell = table.rows[0].cells[col]
        add_inline(cell.paragraphs[0], text, size=10, bold_all=True, white=True)
        shade(cell._tc.get_or_add_tcPr(), DARK_BLUE)
    for row in rows:
        cells = table.add_row().cells
        for col in range(len(header)):
            text = row[col] if col < len(row) else ""
            add_inline(cells[col].paragraphs[0], text, size=9, bold_all=(col == 0))
    doc.add_paragraph()


def add_code(doc, lines):
    for line in lines:
        stripped = line.lstrip(" ")
        indent = NBSP * (len(line) - len(stripped))
        paragraph = doc.add_paragraph()
        paragraph.paragraph_format.space_after = Pt(0)
        shade(paragraph._p.get_or_add_pPr(), CODE_FILL)
        run = paragraph.add_run(indent + clean_text(stripped) if stripped else NBSP)
        run.font.name = CODE_FONT
        run.font.size = Pt(8.5)
    doc.add_paragraph()


def add_image(doc, md_dir, alt, rel_path):
    path = (md_dir / rel_path).resolve()
    if not path.is_file():
        raise SystemExit(f"ERROR: image not found: {path}")
    with Image.open(path) as img:
        img = img.convert("RGB")
        if img.width > MAX_IMAGE_PX:
            img = img.resize((MAX_IMAGE_PX, round(img.height * MAX_IMAGE_PX / img.width)), Image.LANCZOS)
        buffer = io.BytesIO()
        img.save(buffer, "JPEG", quality=JPEG_QUALITY)
        width_in = min(MAX_IMAGE_WIDTH_IN, MAX_IMAGE_HEIGHT_IN * img.width / img.height)
    buffer.seek(0)
    doc.add_picture(buffer, width=Inches(width_in))
    doc.paragraphs[-1].alignment = WD_ALIGN_PARAGRAPH.CENTER
    caption = doc.add_paragraph()
    caption.alignment = WD_ALIGN_PARAGRAPH.CENTER
    run = caption.add_run(clean_text(alt))
    run.font.size = Pt(9)
    run.font.italic = True
    run.font.color.rgb = RGBColor.from_string(GRAY)


def split_row(line):
    cells = re.split(r"(?<!\\)\|", line.strip().strip("|"))
    return [cell.strip().replace("\\|", "|") for cell in cells]


IMAGE = re.compile(r"^!\[([^\]]*)\]\(([^)]+)\)$")
NUMBERED = re.compile(r"^(\d+)\. (.*)$")


def add_list_item(doc, marker, text):
    paragraph = doc.add_paragraph()
    paragraph.paragraph_format.left_indent = Inches(0.3)
    paragraph.paragraph_format.first_line_indent = Inches(-0.2)
    paragraph.paragraph_format.space_after = Pt(2)
    add_inline(paragraph, f"{marker} {text}")


def render(doc, md_path):
    """Render the manual body. Returns nothing; raises SystemExit on a missing image."""
    lines = md_path.read_text(encoding="utf-8").split("\n")
    md_dir = md_path.parent
    i, buffer, item = 0, [], None
    total = len(lines)

    def flush():
        nonlocal buffer, item
        if item:
            add_list_item(doc, item[0], " ".join(item[1]))
        elif buffer:
            add_inline(doc.add_paragraph(), " ".join(buffer))
        buffer, item = [], None

    # The document title becomes the cover; skip the first Markdown heading.
    if lines and lines[0].startswith("# ") and not re.match(r"^# \d", lines[0]):
        i = 1
    while i < total:
        raw = lines[i]
        line = raw.strip()
        if line.startswith("```"):
            flush()
            end = next((j for j in range(i + 1, total) if lines[j].strip().startswith("```")), total)
            add_code(doc, lines[i + 1:end])
            i = end + 1
            continue
        if line.startswith("|") and i + 1 < total and re.match(r"^\s*\|[\s:|-]+\|\s*$", lines[i + 1]):
            flush()
            header, rows = split_row(line), []
            i += 2
            while i < total and lines[i].strip().startswith("|"):
                rows.append(split_row(lines[i]))
                i += 1
            add_table(doc, header, rows)
            continue
        image = IMAGE.match(line)
        if image:
            flush()
            add_image(doc, md_dir, image.group(1), image.group(2))
        elif line == "":
            if item is None or not (i + 1 < total and lines[i + 1].startswith("   ")):
                flush()
        elif line.startswith("### "):
            flush()
            doc.add_paragraph(clean_text(line[4:]), style="Heading 3")
        elif line.startswith("## "):
            flush()
            doc.add_paragraph(clean_text(line[3:]), style="Heading 2")
        elif line.startswith("# "):
            flush()
            if re.match(r"^# \d+\. ", line) and not line.startswith("# 1. "):
                doc.add_page_break()
            doc.add_paragraph(clean_text(line[2:]), style="Heading 1")
        elif line.startswith("- "):
            flush()
            item = ["•", [line[2:]]]
        elif NUMBERED.match(line) and not raw.startswith(" "):
            flush()
            number, text = NUMBERED.match(line).groups()
            item = [f"{number}.", [text]]
        elif item is not None and raw.startswith(" "):
            item[1].append(line)
        else:
            if item is not None:
                flush()
            buffer.append(line)
        i += 1
    flush()


def audit_style(path):
    """Return the paragraphs or cells that break the writing rules; empty means clean."""
    doc = Document(path)
    issues = []
    texts = [("P", p.text) for p in doc.paragraphs]
    texts += [("T", c.text) for t in doc.tables for r in t.rows for c in r.cells]
    for kind, text in texts:
        if "—" in text or "–" in text or "  " in text:
            issues.append(f"{kind}: {text[:60]}")
    return issues


def main():
    md_path = Path(sys.argv[1]) if len(sys.argv) > 1 else DOCS_DIR / "es" / "manual-usuario.md"
    out_path = Path(sys.argv[2]) if len(sys.argv) > 2 else DOCS_DIR / "es" / "manual-usuario.docx"
    if not md_path.is_file():
        raise SystemExit(f"ERROR: manual not found: {md_path}")
    doc = new_document()
    add_cover_and_toc(doc)
    render(doc, md_path)
    doc.save(out_path)
    issues = audit_style(out_path)
    if issues:
        raise SystemExit("ERROR: style audit failed:\n" + "\n".join(issues[:20]))
    print(f"Saved {out_path}; style audit clean")


if __name__ == "__main__":
    main()
