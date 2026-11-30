from pathlib import Path
import re
from docx import Document
from docx.shared import Inches, Pt, RGBColor
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.enum.table import WD_TABLE_ALIGNMENT, WD_CELL_VERTICAL_ALIGNMENT

ROOT = Path(__file__).resolve().parents[1]
source = (ROOT / 'laporan_cinelog.md').read_text(encoding='utf-8').splitlines()
doc = Document()
sec = doc.sections[0]
sec.top_margin = Inches(.65); sec.bottom_margin = Inches(.65)
sec.left_margin = Inches(.75); sec.right_margin = Inches(.75)
styles = doc.styles
styles['Normal'].font.name = 'Aptos'; styles['Normal'].font.size = Pt(9)
styles['Normal'].paragraph_format.space_after = Pt(4)
for sty, size, color in [('Title', 23, '17365D'), ('Heading 1', 16, '17365D'), ('Heading 2', 12, '176B87'), ('Heading 3', 10, '176B87')]:
    styles[sty].font.name='Aptos Display'; styles[sty].font.size=Pt(size); styles[sty].font.bold=True; styles[sty].font.color.rgb=RGBColor.from_string(color)
styles['Title'].paragraph_format.space_after=Pt(8)
styles['Heading 1'].paragraph_format.keep_with_next=True
styles['Heading 2'].paragraph_format.keep_with_next=True

def add_table(lines):
    rows=[]
    for line in lines:
        cells=[c.strip() for c in line.strip().strip('|').split('|')]
        if all(re.fullmatch(r':?-{3,}:?', c.replace(' ','')) for c in cells): continue
        rows.append(cells)
    if not rows: return
    table=doc.add_table(rows=1, cols=len(rows[0])); table.alignment=WD_TABLE_ALIGNMENT.CENTER; table.style='Light Shading Accent 1'
    for i,val in enumerate(rows[0]): table.rows[0].cells[i].text=val
    for row in rows[1:]:
        cells=table.add_row().cells
        for i,val in enumerate(row): cells[i].text=val
    for ri,row in enumerate(table.rows):
        for cell in row.cells:
            cell.vertical_alignment=WD_CELL_VERTICAL_ALIGNMENT.CENTER
            for p in cell.paragraphs:
                p.paragraph_format.space_after=Pt(1)
                for run in p.runs: run.font.size=Pt(7.5)
            if ri==0:
                for p in cell.paragraphs:
                    for run in p.runs: run.bold=True; run.font.color.rgb=RGBColor(255,255,255)

def inline(p, s):
    for part in re.split(r'(\*\*.*?\*\*|`.*?`|\*.*?\*)',s):
        if not part: continue
        if part.startswith('**') and part.endswith('**'): p.add_run(part[2:-2]).bold=True
        elif part.startswith('`') and part.endswith('`'):
            r=p.add_run(part[1:-1]); r.font.name='Consolas'; r.font.size=Pt(8)
        elif part.startswith('*') and part.endswith('*'): p.add_run(part[1:-1]).italic=True
        else: p.add_run(part)

i=0; in_code=False; code=[]
while i<len(source):
    line=source[i]
    if line.startswith('```'):
        if not in_code: in_code=True; code=[]
        else:
            p=doc.add_paragraph(); p.paragraph_format.left_indent=Inches(.15); p.paragraph_format.space_after=Pt(5)
            r=p.add_run('\n'.join(code)); r.font.name='Consolas'; r.font.size=Pt(7)
            in_code=False
        i+=1; continue
    if in_code: code.append(line); i+=1; continue
    if line.startswith('|'):
        block=[]
        while i<len(source) and source[i].startswith('|'): block.append(source[i]); i+=1
        add_table(block); continue
    if not line.strip(): i+=1; continue
    m=re.match(r'^(#{1,3})\s+(.*)',line)
    if m:
        level=len(m.group(1)); p=doc.add_paragraph(style='Title' if level==1 and not doc.paragraphs else f'Heading {level-1}' if level>1 else 'Heading 1'); inline(p,m.group(2)); i+=1; continue
    if line.startswith('- '): p=doc.add_paragraph(style='List Bullet'); inline(p,line[2:]); i+=1; continue
    if re.match(r'^\d+\. ',line): p=doc.add_paragraph(style='List Number'); inline(p,re.sub(r'^\d+\. ','',line)); i+=1; continue
    p=doc.add_paragraph(); inline(p,line); i+=1

for section in doc.sections:
    footer=section.footer.paragraphs[0]; footer.alignment=WD_ALIGN_PARAGRAPH.CENTER
    run=footer.add_run('CINÉLOG  |  Laporan Implementasi Basis Data'); run.font.size=Pt(8); run.font.color.rgb=RGBColor(110,120,130)
out=ROOT/'laporan_cinelog.docx'; doc.save(out); print(out)
