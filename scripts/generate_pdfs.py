from __future__ import annotations

import html
import re
from pathlib import Path

from reportlab.lib import colors
from reportlab.lib.enums import TA_CENTER, TA_JUSTIFY
from reportlab.lib.pagesizes import A4
from reportlab.lib.styles import ParagraphStyle, StyleSheet1, getSampleStyleSheet
from reportlab.lib.units import cm
from reportlab.platypus import (
    ListFlowable,
    ListItem,
    PageBreak,
    Paragraph,
    SimpleDocTemplate,
    Spacer,
    Table,
    TableStyle,
)


PROJECT_ROOT = Path(__file__).resolve().parents[1]
DOCS_DIR = PROJECT_ROOT / "docs"
GROUP_MEMBERS = [
    "Pablo Henrique de Castro Silva (RA: 192312531)",
    "Alison Cesar Rodrigues Junior (RA: 192411414)",
    "Augusto Duarte de Sousa (RA: 192310995)",
]
PROFESSORS = "Edmilson Silva e Nilton Assis"


def build_styles() -> StyleSheet1:
    styles = getSampleStyleSheet()
    styles.add(
        ParagraphStyle(
            name="BodyA3",
            parent=styles["BodyText"],
            fontName="Times-Roman",
            fontSize=11.5,
            leading=16,
            alignment=TA_JUSTIFY,
            spaceAfter=8,
        )
    )
    styles.add(
        ParagraphStyle(
            name="Heading1A3",
            parent=styles["Heading1"],
            fontName="Times-Bold",
            fontSize=20,
            leading=24,
            textColor=colors.HexColor("#7c2d12"),
            spaceBefore=12,
            spaceAfter=10,
        )
    )
    styles.add(
        ParagraphStyle(
            name="Heading2A3",
            parent=styles["Heading2"],
            fontName="Times-Bold",
            fontSize=16,
            leading=20,
            textColor=colors.HexColor("#9a3412"),
            spaceBefore=10,
            spaceAfter=8,
        )
    )
    styles.add(
        ParagraphStyle(
            name="Heading3A3",
            parent=styles["Heading3"],
            fontName="Times-BoldItalic",
            fontSize=13,
            leading=16,
            textColor=colors.HexColor("#92400e"),
            spaceBefore=8,
            spaceAfter=6,
        )
    )
    styles.add(
        ParagraphStyle(
            name="CoverTitle",
            parent=styles["Title"],
            alignment=TA_CENTER,
            fontName="Times-Bold",
            fontSize=24,
            leading=30,
            textColor=colors.HexColor("#7c2d12"),
            spaceAfter=18,
        )
    )
    styles.add(
        ParagraphStyle(
            name="CoverText",
            parent=styles["BodyText"],
            alignment=TA_CENTER,
            fontName="Times-Roman",
            fontSize=13,
            leading=20,
            textColor=colors.HexColor("#334155"),
            spaceAfter=12,
        )
    )
    styles.add(
        ParagraphStyle(
            name="SmallMuted",
            parent=styles["BodyText"],
            alignment=TA_CENTER,
            fontName="Times-Italic",
            fontSize=10,
            leading=14,
            textColor=colors.HexColor("#64748b"),
            spaceAfter=6,
        )
    )
    return styles


def add_page_number(canvas, doc):
    canvas.saveState()
    canvas.setFont("Times-Roman", 9)
    canvas.setFillColor(colors.HexColor("#6b7280"))
    canvas.drawRightString(A4[0] - 2 * cm, 1.2 * cm, f"Página {doc.page}")
    canvas.restoreState()


def inline_markdown_to_reportlab(text: str) -> str:
    escaped = html.escape(text.strip())
    escaped = re.sub(r"`([^`]+)`", r'<font face="Courier">\1</font>', escaped)
    escaped = re.sub(r"\*\*([^*]+)\*\*", r"<b>\1</b>", escaped)
    escaped = re.sub(r"\*([^*]+)\*", r"<i>\1</i>", escaped)
    return escaped.replace("  ", "<br/>")


def parse_table(table_lines: list[str], styles: StyleSheet1):
    rows: list[list[str]] = []
    for index, line in enumerate(table_lines):
        parts = [cell.strip() for cell in line.strip().strip("|").split("|")]
        if index == 1 and all(set(cell) <= {"-", ":"} for cell in parts):
            continue
        rows.append(parts)

    if not rows:
        return []

    data = []
    for row in rows:
        data.append([Paragraph(inline_markdown_to_reportlab(cell), styles["BodyA3"]) for cell in row])

    table = Table(data, hAlign="LEFT")
    table.setStyle(
        TableStyle(
            [
                ("BACKGROUND", (0, 0), (-1, 0), colors.HexColor("#fce7c4")),
                ("TEXTCOLOR", (0, 0), (-1, 0), colors.HexColor("#7c2d12")),
                ("GRID", (0, 0), (-1, -1), 0.6, colors.HexColor("#d6c0a3")),
                ("VALIGN", (0, 0), (-1, -1), "TOP"),
                ("PADDING", (0, 0), (-1, -1), 6),
                ("BACKGROUND", (0, 1), (-1, -1), colors.HexColor("#fffaf4")),
            ]
        )
    )
    return [table, Spacer(1, 0.18 * cm)]


def paragraph_from_lines(lines: list[str], styles: StyleSheet1):
    text = " ".join(line.strip() for line in lines if line.strip())
    if not text:
        return []
    return [Paragraph(inline_markdown_to_reportlab(text), styles["BodyA3"])]


def parse_markdown(markdown_text: str, styles: StyleSheet1):
    story = []
    lines = markdown_text.splitlines()
    i = 0

    while i < len(lines):
        line = lines[i].rstrip()

        if not line.strip():
            i += 1
            continue

        if line.startswith("# "):
            story.append(Paragraph(inline_markdown_to_reportlab(line[2:]), styles["Heading1A3"]))
            i += 1
            continue

        if line.startswith("## "):
            story.append(Paragraph(inline_markdown_to_reportlab(line[3:]), styles["Heading2A3"]))
            i += 1
            continue

        if line.startswith("### "):
            story.append(Paragraph(inline_markdown_to_reportlab(line[4:]), styles["Heading3A3"]))
            i += 1
            continue

        if line.lstrip().startswith("|"):
            table_lines = []
            while i < len(lines) and lines[i].lstrip().startswith("|"):
                table_lines.append(lines[i])
                i += 1
            story.extend(parse_table(table_lines, styles))
            continue

        if re.match(r"^\s*-\s+", line):
            items = []
            while i < len(lines) and re.match(r"^\s*-\s+", lines[i]):
                item_text = re.sub(r"^\s*-\s+", "", lines[i]).strip()
                items.append(
                    ListItem(Paragraph(inline_markdown_to_reportlab(item_text), styles["BodyA3"]))
                )
                i += 1
            story.append(ListFlowable(items, bulletType="bullet", start="circle", leftIndent=18))
            story.append(Spacer(1, 0.12 * cm))
            continue

        if re.match(r"^\s*\d+\.\s+", line):
            items = []
            while i < len(lines) and re.match(r"^\s*\d+\.\s+", lines[i]):
                item_text = re.sub(r"^\s*\d+\.\s+", "", lines[i]).strip()
                items.append(
                    ListItem(Paragraph(inline_markdown_to_reportlab(item_text), styles["BodyA3"]))
                )
                i += 1
            story.append(ListFlowable(items, bulletType="1", leftIndent=18))
            story.append(Spacer(1, 0.12 * cm))
            continue

        paragraph_lines = [line]
        i += 1
        while i < len(lines):
            next_line = lines[i].rstrip()
            if (
                not next_line.strip()
                or next_line.startswith("#")
                or next_line.lstrip().startswith("|")
                or re.match(r"^\s*-\s+", next_line)
                or re.match(r"^\s*\d+\.\s+", next_line)
            ):
                break
            paragraph_lines.append(next_line)
            i += 1
        story.extend(paragraph_from_lines(paragraph_lines, styles))

    return story


def build_cover(styles: StyleSheet1):
    members_text = "Integrantes: " + "; ".join(GROUP_MEMBERS)
    return [
        Spacer(1, 4.6 * cm),
        Paragraph("ÂNIMA EDUCAÇÃO", styles["CoverText"]),
        Paragraph("Curso de Ciência da Computação", styles["CoverText"]),
        Paragraph("UC: Inteligência Artificial", styles["CoverText"]),
        Spacer(1, 1.4 * cm),
        Paragraph("A3 - Recomendação de Filmes com Python/Colab e PHP", styles["CoverTitle"]),
        Paragraph(
            "Sistema inteligente de recomendação de filmes com agrupamento K-Means, execução acadêmica em Python/Colab e dashboard em PHP.",
            styles["CoverText"],
        ),
        Spacer(1, 1.2 * cm),
        Paragraph(members_text, styles["CoverText"]),
        Paragraph(f"Professor(es): {PROFESSORS}", styles["CoverText"]),
        Paragraph("Unidade: UNA Bom Despacho", styles["CoverText"]),
        Spacer(1, 2.6 * cm),
        Paragraph("Bom Despacho - MG", styles["CoverText"]),
        Paragraph("2026", styles["CoverText"]),
        PageBreak(),
    ]


def export_pdf(input_path: Path, output_path: Path, styles: StyleSheet1, add_cover: bool = False):
    content = input_path.read_text(encoding="utf-8")
    story = []
    if add_cover:
        story.extend(build_cover(styles))
    story.extend(parse_markdown(content, styles))

    doc = SimpleDocTemplate(
        str(output_path),
        pagesize=A4,
        leftMargin=2.2 * cm,
        rightMargin=2.2 * cm,
        topMargin=2.2 * cm,
        bottomMargin=2.0 * cm,
        title=input_path.stem,
        author="Codex",
    )
    doc.build(story, onFirstPage=add_page_number, onLaterPages=add_page_number)


def export_combined_pdf(styles: StyleSheet1):
    combined_output = DOCS_DIR / "entrega_a3_final.pdf"
    story = []
    story.extend(build_cover(styles))
    story.extend(parse_markdown((DOCS_DIR / "relatorio_a3.md").read_text(encoding="utf-8"), styles))
    story.append(PageBreak())
    story.append(Paragraph("Anexo - Roteiro de Apresentação", styles["Heading1A3"]))
    story.extend(parse_markdown((DOCS_DIR / "roteiro_apresentacao.md").read_text(encoding="utf-8"), styles))

    doc = SimpleDocTemplate(
        str(combined_output),
        pagesize=A4,
        leftMargin=2.2 * cm,
        rightMargin=2.2 * cm,
        topMargin=2.2 * cm,
        bottomMargin=2.0 * cm,
        title="Entrega A3 Final",
        author="Codex",
    )
    doc.build(story, onFirstPage=add_page_number, onLaterPages=add_page_number)


def main():
    styles = build_styles()
    export_pdf(DOCS_DIR / "relatorio_a3.md", DOCS_DIR / "relatorio_a3.pdf", styles, add_cover=True)
    export_pdf(
        DOCS_DIR / "documentacao_entrega_professor.md",
        DOCS_DIR / "documentacao_entrega_professor.pdf",
        styles,
        add_cover=True,
    )
    export_pdf(DOCS_DIR / "roteiro_apresentacao.md", DOCS_DIR / "roteiro_apresentacao.pdf", styles)
    export_combined_pdf(styles)
    print("PDFs gerados com sucesso em docs/.")


if __name__ == "__main__":
    main()
