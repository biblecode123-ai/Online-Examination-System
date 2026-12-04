import { useId, useRef, useState } from 'react';
import {
  BarChart3,
  Bold,
  Code,
  Heading2,
  ImageIcon,
  ImagePlus,
  Italic,
  Link2,
  List,
  ListOrdered,
  Minus,
  Eye,
  Quote,
  Table,
} from 'lucide-react';
import { renderRichText } from '../lib/richText';

type WrapKind = 'wrap' | 'prefix' | 'insert';

interface ToolbarAction {
  label: string;
  kind: WrapKind;
  /** For `wrap`: the marker pair. For `prefix`/`insert`: the text inserted. */
  value: string;
  /** For `insert` only: what the inserted block replaces, if anything. */
  sample?: string;
  icon: typeof Bold;
}

const ACTIONS: ToolbarAction[] = [
  { label: 'Bold', kind: 'wrap', value: '**', icon: Bold },
  { label: 'Italic', kind: 'wrap', value: '*', icon: Italic },
  { label: 'Heading', kind: 'prefix', value: '## ', icon: Heading2 },
  { label: 'Bulleted list', kind: 'prefix', value: '- ', icon: List },
  { label: 'Numbered list', kind: 'prefix', value: '1. ', icon: ListOrdered },
  { label: 'Quote', kind: 'prefix', value: '> ', icon: Quote },
  { label: 'Code block', kind: 'wrap', value: '```', icon: Code },
  { label: 'Link', kind: 'insert', value: '[link text](https://example.com)', icon: Link2 },
  { label: 'Image', kind: 'insert', value: '![describe the image](https://…)', icon: ImageIcon },
  { label: 'Divider', kind: 'insert', value: '---', icon: Minus },
];

/** Apply one toolbar action to the current value/selection. */
function applyAction(
  value: string,
  start: number,
  end: number,
  action: ToolbarAction,
): { value: string; caret: number } {
  const selected = value.slice(start, end);

  if (action.kind === 'wrap') {
    const marker = action.value;
    const middle = selected || 'text';
    const next = `${value.slice(0, start)}${marker}${middle}${marker}${value.slice(end)}`;
    return { value: next, caret: start + marker.length + middle.length + marker.length };
  }

  if (action.kind === 'prefix') {
    const lineStart = value.lastIndexOf('\n', start - 1) + 1;
    const lineEnd = value.indexOf('\n', end);
    const stop = lineEnd === -1 ? value.length : lineEnd;
    const block = value
      .slice(lineStart, stop)
      .split('\n')
      .map((line) => `${action.value}${line}`)
      .join('\n');
    const next = `${value.slice(0, lineStart)}${block}${value.slice(stop)}`;
    return { value: next, caret: lineStart + block.length };
  }

  // insert
  const next = `${value.slice(0, start)}${action.value}${value.slice(end)}`;
  return { value: next, caret: start + action.value.length };
}

/**
 * Plain-textarea editor with a markdown-lite formatting toolbar and a live
 * preview, used for reading passages (which may carry tables, headings, lists
 * and images that the question refers to). The stored value stays plain text —
 * `renderRichText` turns it into sanitised HTML everywhere it is displayed.
 */
export function RichTextEditor({
  value,
  onChange,
  rows = 6,
  placeholder,
  ariaLabel,
  testId,
}: {
  value: string;
  onChange: (next: string) => void;
  rows?: number;
  placeholder?: string;
  ariaLabel?: string;
  testId?: string;
}) {
  const textareaRef = useRef<HTMLTextAreaElement>(null);
  const imageInputRef = useRef<HTMLInputElement>(null);
  const [showPreview, setShowPreview] = useState(false);
  const [imageError, setImageError] = useState('');
  const [showTableDialog, setShowTableDialog] = useState(false);
  const [tableRows, setTableRows] = useState(3);
  const [tableCols, setTableCols] = useState(3);
  const [showChartDialog, setShowChartDialog] = useState(false);
  const [chartType, setChartType] = useState<'bar' | 'line'>('bar');
  const [chartTitle, setChartTitle] = useState('Chart title');
  const [chartLabels, setChartLabels] = useState('2023, 2024, 2025');
  const [chartValues, setChartValues] = useState('12, 18, 25');
  const previewId = useId();

  const run = (action: ToolbarAction) => {
    const el = textareaRef.current;
    if (!el) return;
    const result = applyAction(value, el.selectionStart, el.selectionEnd, action);
    onChange(result.value);
    // Keep focus and put the caret where the edit landed.
    requestAnimationFrame(() => {
      el.focus();
      el.setSelectionRange(result.caret, result.caret);
    });
  };

  const isSeparatorRow = (cells: string[]) =>
    cells.length > 0 && cells.every((c) => /^:?-{2,}:?$/.test(c));

  const transformTable = (op: 'addRow' | 'addCol' | 'removeRow' | 'removeCol') => {
    const el = textareaRef.current;
    if (!el) return;
    // Use the start of any selection so a highlighted range still resolves
    // to the table that contains it.
    const caret = Math.min(el.selectionStart ?? value.length, el.selectionEnd ?? value.length);
    const lines = value.split('\n');
    let idx = 0, pos = 0;
    while (idx < lines.length && pos + lines[idx].length + 1 <= caret) {
      pos += lines[idx].length + 1;
      idx++;
    }
    if (idx >= lines.length) idx = Math.max(0, lines.length - 1);
    // Bail out cleanly when the caret is not on a table row.
    if (!lines[idx] || !lines[idx].trim() || !lines[idx].includes('|')) return;
    let start = idx, end = idx;
    while (start > 0 && lines[start - 1].trim() !== '' && lines[start - 1].includes('|')) start--;
    while (end < lines.length - 1 && lines[end + 1].trim() !== '' && lines[end + 1].includes('|')) end++;
    const block = lines.slice(start, end + 1);
    if (block.length < 2) return;
    // Validate that this is actually a table (header + separator).
    const headerCells = block[0].trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map((c) => c.trim());
    const sepCells = block[1].trim().replace(/^\|/, '').replace(/\|$/, '').split('|').map((c) => c.trim());
    if (headerCells.length === 0 || !sepCells.every((c) => /^:?-{2,}:?$/.test(c))) return;

    const parsed = block.map((line) => {
      const lead = (line.match(/^\s*/) || [''])[0];
      const trimmed = line.trim();
      const inner =
        trimmed.startsWith('|') && trimmed.endsWith('|')
          ? trimmed.slice(1, -1)
          : trimmed;
      const cells = inner.split('|').map((c) => c.trim());
      return { lead, cells };
    });

    const cols = parsed[0].cells.length;
    let newParsed: { lead: string; cells: string[] }[];

    if (op === 'addRow') {
      newParsed = [
        ...parsed,
        { lead: parsed[parsed.length - 1].lead, cells: Array(cols).fill('') },
      ];
    } else if (op === 'removeRow') {
      newParsed = parsed.length > 2 ? parsed.slice(0, -1) : parsed;
    } else if (op === 'addCol') {
      newParsed = parsed.map((row) => {
        const cells = [...row.cells];
        cells.push(isSeparatorRow(row.cells) ? '---' : '');
        return { lead: row.lead, cells };
      });
    } else {
      // removeCol
      newParsed = parsed.map((row) => {
        if (row.cells.length <= 1) return row;
        return { lead: row.lead, cells: row.cells.slice(0, -1) };
      });
    }

    const rebuild = (row: { lead: string; cells: string[] }) =>
      row.lead + '| ' + row.cells.join(' | ') + ' |';

    const newBlock = newParsed.map(rebuild);
    const newLines = [...lines.slice(0, start), ...newBlock, ...lines.slice(end + 1)];
    onChange(newLines.join('\n'));
    requestAnimationFrame(() => {
      const target = textareaRef.current;
      if (!target) return;
      target.focus();
      target.setSelectionRange(caret, caret);
    });
  };

  const insertChart = () => {
    const el = textareaRef.current;
    const start = el?.selectionStart ?? value.length;
    const end = el?.selectionEnd ?? value.length;
    const labels = chartLabels.split(',').map((s) => s.trim()).filter(Boolean);
    const values = chartValues.split(',').map((s) => Number(s.trim())).filter((n) => !Number.isNaN(n));
    const payload = JSON.stringify({ type: chartType, title: chartTitle, labels, values });
    const snippet = ['```chart', payload, '```'].join('\n');
    onChange(`${value.slice(0, start)}${snippet}${value.slice(end)}`);
    setShowChartDialog(false);
    requestAnimationFrame(() => {
      const target = textareaRef.current;
      if (!target) return;
      target.focus();
      const caret = start + snippet.length;
      target.setSelectionRange(caret, caret);
    });
  };

  const insertTable = () => {
    const el = textareaRef.current;
    const start = el?.selectionStart ?? value.length;
    const end = el?.selectionEnd ?? value.length;
    const cols = Math.max(1, Math.min(tableCols, 12));
    const rows = Math.max(1, Math.min(tableRows, 20));
    const header = '| ' + Array.from({ length: cols }, (_, i) => `Column ${i + 1}`).join(' | ') + ' |';
    const sep = '| ' + Array.from({ length: cols }, () => '---').join(' | ') + ' |';
    const body = Array.from({ length: rows }, (_, r) =>
      '| ' + Array.from({ length: cols }, () => '').join(' | ') + ' |',
    ).join('\n');
    const snippet = `${header}\n${sep}\n${body}`;
    onChange(`${value.slice(0, start)}${snippet}${value.slice(end)}`);
    setShowTableDialog(false);
    requestAnimationFrame(() => {
      const target = textareaRef.current;
      if (!target) return;
      target.focus();
      const caret = start + snippet.length;
      target.setSelectionRange(caret, caret);
    });
  };

  /**
   * Insert a picked picture inline as a data URL.
   *
   * The separate question-image column stores a path on the API host, which
   * the API does not currently serve, so a picture kept inside the content
   * itself is what reliably reaches the preview and the student.
   */
  const insertImageFile = (file: File) => {
    if (!file.type.startsWith('image/')) {
      setImageError('Choose an image file (PNG, JPEG, GIF or WebP).');
      return;
    }
    if (file.size > 1_500_000) {
      setImageError('Image is larger than 1.5 MB — use a smaller file or link it by URL.');
      return;
    }
    setImageError('');
    const reader = new FileReader();
    reader.onload = () => {
      const el = textareaRef.current;
      const start = el?.selectionStart ?? value.length;
      const end = el?.selectionEnd ?? value.length;
      const alt = file.name.replace(/\.[^.]+$/, '') || 'figure';
      const snippet = `![${alt}](${String(reader.result ?? '')})`;
      onChange(`${value.slice(0, start)}${snippet}${value.slice(end)}`);
      requestAnimationFrame(() => {
        const target = textareaRef.current;
        if (!target) return;
        target.focus();
        const caret = start + snippet.length;
        target.setSelectionRange(caret, caret);
      });
    };
    reader.onerror = () => setImageError('That image could not be read.');
    reader.readAsDataURL(file);
  };

  return (
    <div className="rte" data-testid={testId ? `${testId}-rte` : undefined}>
      <div className="rte-toolbar" role="toolbar" aria-label="Formatting">
        {ACTIONS.map((action) => (
          <button
            key={action.label}
            type="button"
            className="rte-button"
            title={action.label}
            aria-label={action.label}
            onClick={() => run(action)}
          >
            <action.icon size={14} />
            <span className="rte-button-label">{action.label}</span>
          </button>
        ))}
        <button
          type="button"
          className="rte-button"
          title="Insert image file"
          aria-label="Insert image file"
          onClick={() => imageInputRef.current?.click()}
        >
          <ImagePlus size={14} />
          <span className="rte-button-label">Image file</span>
        </button>
        <input
          ref={imageInputRef}
          type="file"
          accept="image/*"
          hidden
          onChange={(e) => {
            const file = e.target.files?.[0];
            if (file) insertImageFile(file);
            e.target.value = '';
          }}
        />
        <button
          type="button"
          className="rte-button"
          title="Insert table"
          aria-label="Insert table"
          onClick={() => setShowTableDialog(true)}
        >
          <Table size={14} />
          <span className="rte-button-label">Table</span>
        </button>
        <button
          type="button"
          className="rte-button"
          title="Insert chart"
          aria-label="Insert chart"
          onClick={() => setShowChartDialog(true)}
        >
          <BarChart3 size={14} />
          <span className="rte-button-label">Chart</span>
        </button>
        <button type="button" className="rte-button" title="Add row" aria-label="Add row" onClick={() => transformTable('addRow')}>
          <span className="rte-button-label">+Row</span>
        </button>
        <button type="button" className="rte-button" title="Remove row" aria-label="Remove row" onClick={() => transformTable('removeRow')}>
          <span className="rte-button-label">-Row</span>
        </button>
        <button type="button" className="rte-button" title="Add column" aria-label="Add column" onClick={() => transformTable('addCol')}>
          <span className="rte-button-label">+Col</span>
        </button>
        <button type="button" className="rte-button" title="Remove column" aria-label="Remove column" onClick={() => transformTable('removeCol')}>
          <span className="rte-button-label">-Col</span>
        </button>
        <button
          type="button"
          className={`rte-button rte-preview-toggle${showPreview ? ' is-active' : ''}`}
          aria-pressed={showPreview}
          onClick={() => setShowPreview((previous) => !previous)}
          data-testid={testId ? `${testId}-preview-toggle` : undefined}
        >
          <Eye size={14} /> {showPreview ? 'Edit' : 'Preview'}
        </button>
      </div>

      <textarea
        ref={textareaRef}
        className="rte-input"
        rows={rows}
        value={value}
        placeholder={placeholder}
        aria-label={ariaLabel}
        onChange={(e) => onChange(e.target.value)}
        data-testid={testId}
      />

      {showPreview && (
        <div className="rte-preview" aria-live="polite">
          {value.trim() ? (
            <div
              className="passage-body passage-rich"
              dangerouslySetInnerHTML={{ __html: renderRichText(value) }}
            />
          ) : (
            <small className="text-muted">Nothing to preview yet.</small>
          )}
        </div>
      )}

      <small className="field-hint">
        Headings (#), bold (**text**), lists (- item), quotes (&gt;), tables
        (| a | b |), images and charts (the chart button inserts an editable bar/line
        chart) are supported.
      </small>
      {imageError && (
        <small className="field-error" role="alert">
          {imageError}
        </small>
      )}

      {showTableDialog && (
        <div className="rte-dialog-scrim" role="dialog" aria-modal="true" aria-label="Insert table">
          <div className="rte-dialog">
            <h3>Insert table</h3>
            <label>
              Rows
              <input
                type="number"
                min={1}
                max={20}
                value={tableRows}
                onChange={(e) => setTableRows(Number(e.target.value) || 1)}
              />
            </label>
            <label>
              Columns
              <input
                type="number"
                min={1}
                max={12}
                value={tableCols}
                onChange={(e) => setTableCols(Number(e.target.value) || 1)}
              />
            </label>
            <div className="rte-dialog-actions">
              <button type="button" className="rte-button" onClick={() => setShowTableDialog(false)}>
                Cancel
              </button>
              <button type="button" className="rte-button" onClick={insertTable}>
                Insert
              </button>
            </div>
          </div>
        </div>
      )}

      {showChartDialog && (
        <div className="rte-dialog-scrim" role="dialog" aria-modal="true" aria-label="Insert chart">
          <div className="rte-dialog">
            <h3>Insert chart</h3>
            <label>
              Type
              <select value={chartType} onChange={(e) => setChartType(e.target.value as 'bar' | 'line')}>
                <option value="bar">Bar</option>
                <option value="line">Line</option>
              </select>
            </label>
            <label>
              Title
              <input value={chartTitle} onChange={(e) => setChartTitle(e.target.value)} />
            </label>
            <label>
              Labels (comma separated)
              <input value={chartLabels} onChange={(e) => setChartLabels(e.target.value)} />
            </label>
            <label>
              Values (comma separated)
              <input value={chartValues} onChange={(e) => setChartValues(e.target.value)} />
            </label>
            <div className="rte-chart-preview" aria-label="Chart preview">
              {(() => {
                const vals = chartValues.split(',').map((s) => Number(s.trim())).filter((n) => !Number.isNaN(n));
                const max = Math.max(1, ...vals);
                return vals.map((v, i) => (
                  <div key={i} className="rte-chart-bar" style={{ height: `${(v / max) * 100}%` }} title={String(v)} />
                ));
              })()}
            </div>
            <div className="rte-dialog-actions">
              <button type="button" className="rte-button" onClick={() => setShowChartDialog(false)}>
                Cancel
              </button>
              <button type="button" className="rte-button" onClick={insertChart}>
                Insert
              </button>
            </div>
          </div>
        </div>
      )}
    </div>
  );
}
