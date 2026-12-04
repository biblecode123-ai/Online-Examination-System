/**
 * Dependency-free rich-text rendering for teacher-authored content that is
 * stored as plain text (reading passages).
 *
 * Teachers write a small, predictable markdown subset — headings, bold/italic,
 * links, images, bullet/numbered lists, quotes, fenced code and pipe tables —
 * so a passage can carry the data a question refers to (a table of values, a
 * schedule, a diagram caption) without the CMS shipping an editor library.
 *
 * Safety: every line is HTML-escaped before any markup is generated, then the
 * result goes through the same allow-list sanitizer used for exam
 * instructions (`sanitizeHtml`), so authored content can never inject script.
 * Content that already contains HTML tags (CMS-authored instructions/shared
 * material) skips the markdown pass and is sanitised directly.
 */
import { sanitizeHtml } from './sanitize';
import { resolveQuestionImage } from './api';

const HTML_LIKE = /<[a-z][^>]*>/i;

/** A row like `| a | b |` or `a | b`, with a `| --- | --- |` separator after it. */
const TABLE_SEPARATOR = /^\s*\|?\s*:?-{2,}:?\s*(\|\s*:?-{2,}:?\s*)+\|?\s*$/;

function escapeHtml(value: string): string {
  return value
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;');
}

/** Inline markup: `code`, **bold**, *italic*, [link](https://…), ![alt](https://…). */
function renderInline(escaped: string): string {
  return escaped
    .replace(/!\[([^\]]*)\]\(([^)\s]+)\)/g, (_match, alt: string, url: string) => {
      const src = resolveQuestionImage(url) ?? url;
      return '<img src="' + src + '" alt="' + alt + '" loading="lazy" />';
    })
    // Older question banks often store [image](url) as a link rather than Markdown image syntax.
    .replace(/\[image\]\(([^)\s]+)\)/gi, (_match, url: string) => {
      const src = resolveQuestionImage(url) ?? url;
      return '<img src="' + src + '" alt="Question image" loading="lazy" />';
    })
    .replace(
      /\[([^\]]+)\]\((https?:\/\/[^)\s]+)\)/g,
      '<a href="$2" target="_blank" rel="noopener noreferrer">$1</a>',
    )
    .replace(/\x60([^\x60]+)\x60/g, '<code>$1</code>')
    .replace(/\*\*([^*]+)\*\*/g, '<strong>$1</strong>')
    .replace(/\*([^*\n]+)\*/g, '<em>$1</em>');
}

function renderTableRow(row: string, header: boolean): string {
  const tag = header ? 'th' : 'td';
  return row
    .trim()
    .replace(/^\|/, '')
    .replace(/\|$/, '')
    .split('|')
    .map((cell) => `<${tag}>${renderInline(escapeHtml(cell.trim()))}</${tag}>`)
    .join('');
}

/** Convert the markdown-lite subset to HTML. Output is sanitised by the caller. */
function markdownToHtml(text: string): string {
  const lines = text.replace(/\r\n?/g, '\n').split('\n');
  const out: string[] = [];
  let paragraph: string[] = [];
  let i = 0;

  const flushParagraph = () => {
    if (!paragraph.length) return;
    out.push(`<p>${paragraph.map((line) => renderInline(escapeHtml(line))).join('<br />')}</p>`);
    paragraph = [];
  };

  while (i < lines.length) {
    const line = lines[i];

    // Fenced code block
    if (/^\s*```/.test(line)) {
      flushParagraph();
      const body: string[] = [];
      i++;
      while (i < lines.length && !/^\s*```/.test(lines[i])) {
        body.push(lines[i]);
        i++;
      }
      i++; // consume the closing fence (or stop at EOF)
      out.push(`<pre><code>${escapeHtml(body.join('\n'))}</code></pre>`);
      continue;
    }

    // Pipe table: header row followed by a `| --- |` separator row
    if (line.includes('|') && i + 1 < lines.length && TABLE_SEPARATOR.test(lines[i + 1])) {
      flushParagraph();
      const header = renderTableRow(line, true);
      const body: string[] = [];
      i += 2;
      while (i < lines.length && lines[i].trim() && lines[i].includes('|')) {
        body.push(`<tr>${renderTableRow(lines[i], false)}</tr>`);
        i++;
      }
      out.push(
        `<table><thead><tr>${header}</tr></thead><tbody>${body.join('')}</tbody></table>`,
      );
      continue;
    }

    // Heading
    const heading = /^(#{1,6})\s+(.*)$/.exec(line);
    if (heading) {
      flushParagraph();
      const level = Math.min(6, heading[1].length);
      out.push(`<h${level}>${renderInline(escapeHtml(heading[2].trim()))}</h${level}>`);
      i++;
      continue;
    }

    // Horizontal rule
    if (/^\s*(-{3,}|\*{3,}|_{3,})\s*$/.test(line)) {
      flushParagraph();
      out.push('<hr />');
      i++;
      continue;
    }

    // Blockquote
    if (/^\s*>\s?/.test(line)) {
      flushParagraph();
      const body: string[] = [];
      while (i < lines.length && /^\s*>\s?/.test(lines[i])) {
        body.push(lines[i].replace(/^\s*>\s?/, ''));
        i++;
      }
      out.push(
        `<blockquote><p>${body.map((l) => renderInline(escapeHtml(l))).join('<br />')}</p></blockquote>`,
      );
      continue;
    }

    // Bullet list
    if (/^\s*[-*+]\s+/.test(line)) {
      flushParagraph();
      const items: string[] = [];
      while (i < lines.length && /^\s*[-*+]\s+/.test(lines[i])) {
        items.push(
          `<li>${renderInline(escapeHtml(lines[i].replace(/^\s*[-*+]\s+/, '')))}</li>`,
        );
        i++;
      }
      out.push(`<ul>${items.join('')}</ul>`);
      continue;
    }

    // Numbered list
    if (/^\s*\d+[.)]\s+/.test(line)) {
      flushParagraph();
      const items: string[] = [];
      while (i < lines.length && /^\s*\d+[.)]\s+/.test(lines[i])) {
        items.push(
          `<li>${renderInline(escapeHtml(lines[i].replace(/^\s*\d+[.)]\s+/, '')))}</li>`,
        );
        i++;
      }
      out.push(`<ol>${items.join('')}</ol>`);
      continue;
    }

    // Blank line closes the paragraph
    if (!line.trim()) {
      flushParagraph();
      i++;
      continue;
    }

    paragraph.push(line);
    i++;
  }

  flushParagraph();
  return out.join('\n');
}

// ---------------------------------------------------------------------------
// Charts
// ---------------------------------------------------------------------------

/** A fenced block the question editor inserts: ```chart …json… ``` */
const CHART_FENCE = /```chart[^\n]*\n([\s\S]*?)```/gi;

interface ChartSpec {
  type?: string;
  title?: string;
  labels?: unknown[];
  values?: unknown[];
}

const CHART_W = 520;
const CHART_H = 300;

function formatTick(value: number): string {
  return Number(value.toFixed(2)).toString();
}

/**
 * Build an SVG bar/line chart from a chart block.
 *
 * Only numbers are read from the authored JSON and every label is HTML-escaped
 * before it is placed in the markup, so a chart can never carry markup of its
 * own — this output is appended after `sanitizeHtml`, not fed through it.
 */
function renderChartFigure(raw: string): string {
  const fallback = `<pre class="rt-chart-fallback">${escapeHtml(raw.trim())}</pre>`;

  let spec: ChartSpec;
  try {
    spec = JSON.parse(raw.trim()) as ChartSpec;
  } catch {
    return fallback;
  }
  if (!spec || typeof spec !== 'object') return fallback;

  const labels = Array.isArray(spec.labels) ? spec.labels.map((label) => String(label)) : [];
  const values = Array.isArray(spec.values) ? spec.values.map((value) => Number(value)) : [];
  const count = Math.min(labels.length, values.length);
  if (!count) return fallback;

  const series = values.slice(0, count);
  if (series.some((value) => !Number.isFinite(value))) return fallback;

  const title = typeof spec.title === 'string' ? spec.title : '';
  const isLine = spec.type === 'line';

  const lowest = Math.min(0, ...series);
  const highest = Math.max(0, ...series);
  const span = highest - lowest || 1;

  const padLeft = 46;
  const padRight = 16;
  const padTop = title ? 42 : 20;
  const padBottom = 40;
  const plotWidth = CHART_W - padLeft - padRight;
  const plotHeight = CHART_H - padTop - padBottom;
  const yFor = (value: number) => padTop + plotHeight - ((value - lowest) / span) * plotHeight;

  const parts: string[] = [];
  if (title) {
    parts.push(
      `<text x="${padLeft}" y="24" font-size="14" font-weight="600" fill="#0f172a">${escapeHtml(title)}</text>`,
    );
  }

  // Horizontal gridlines with their value on the left axis.
  const ticks = 4;
  for (let tick = 0; tick <= ticks; tick += 1) {
    const value = lowest + (span * tick) / ticks;
    const y = yFor(value);
    parts.push(
      `<line x1="${padLeft}" y1="${y.toFixed(1)}" x2="${CHART_W - padRight}" y2="${y.toFixed(1)}" stroke="#e2e8f0" stroke-width="1" />`,
      `<text x="${padLeft - 8}" y="${(y + 4).toFixed(1)}" text-anchor="end" font-size="11" fill="#64748b">${escapeHtml(formatTick(value))}</text>`,
    );
  }

  const band = plotWidth / count;
  const centreFor = (index: number) => padLeft + band * index + band / 2;
  const baseline = yFor(0);

  if (isLine) {
    const points = series
      .map((value, index) => `${centreFor(index).toFixed(1)},${yFor(value).toFixed(1)}`)
      .join(' ');
    parts.push(
      `<polyline points="${points}" fill="none" stroke="#4f46e5" stroke-width="2.5" stroke-linejoin="round" stroke-linecap="round" />`,
    );
    series.forEach((value, index) => {
      parts.push(
        `<circle cx="${centreFor(index).toFixed(1)}" cy="${yFor(value).toFixed(1)}" r="3.5" fill="#4f46e5" />`,
      );
    });
  } else {
    const barWidth = Math.min(56, band * 0.6);
    series.forEach((value, index) => {
      const top = yFor(value);
      const height = Math.abs(baseline - top) || 2;
      parts.push(
        `<rect x="${(centreFor(index) - barWidth / 2).toFixed(1)}" y="${Math.min(top, baseline).toFixed(1)}" width="${barWidth.toFixed(1)}" height="${height.toFixed(1)}" rx="3" fill="#4f46e5" />`,
      );
    });
  }

  // Category labels along the bottom, shortened so they never run together.
  labels.slice(0, count).forEach((label, index) => {
    const short = label.length > 12 ? `${label.slice(0, 11)}…` : label;
    parts.push(
      `<text x="${centreFor(index).toFixed(1)}" y="${CHART_H - padBottom + 18}" text-anchor="middle" font-size="11" fill="#475569">${escapeHtml(short)}</text>`,
    );
  });

  const ariaLabel = title || `${isLine ? 'Line' : 'Bar'} chart`;
  return (
    `<figure class="rt-chart">` +
    `<svg viewBox="0 0 ${CHART_W} ${CHART_H}" role="img" aria-label="${escapeHtml(ariaLabel)}">` +
    parts.join('') +
    `</svg></figure>`
  );
}

/**
 * Render teacher-authored text to sanitised HTML for `dangerouslySetInnerHTML`.
 * Returns '' for empty content, so callers can guard with a plain truthiness check.
 *
 * Fenced `chart` blocks are drawn to SVG by this module (numbers only) and are
 * appended after sanitising, so the allow-list never has to accept SVG input.
 */
export function renderRichText(source: string | null | undefined): string {
  // Imported question banks sometimes store literal \n sequences instead of real line breaks.
  const text = (source ?? '').replace(/\\r\\n|\\n|\\r/g, '\n').trim();
  if (!text) return '';
  if (HTML_LIKE.test(text)) return sanitizeHtml(text);

  const output: string[] = [];
  let lastIndex = 0;
  CHART_FENCE.lastIndex = 0;
  let match: RegExpExecArray | null;
  while ((match = CHART_FENCE.exec(text)) !== null) {
    if (match.index > lastIndex) {
      output.push(sanitizeHtml(markdownToHtml(text.slice(lastIndex, match.index))));
    }
    output.push(renderChartFigure(match[1]));
    lastIndex = CHART_FENCE.lastIndex;
  }
  if (lastIndex < text.length) {
    output.push(sanitizeHtml(markdownToHtml(text.slice(lastIndex))));
  }
  return output.join('');
}
