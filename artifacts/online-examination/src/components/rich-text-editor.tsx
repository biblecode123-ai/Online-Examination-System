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
  {
    label: 'Table',
    kind: 'insert',
    value:
      '| Item | Value |\n| --- | --- |\n| Row 1 |  |\n| Row 2 |  |',
    icon: Table,
  },
  {
    label: 'Chart',
    kind: 'insert',
    // The renderer draws this block as an SVG chart; swap `bar` for `line`.
    value: [
      '```chart',
      '{"type":"bar","title":"Chart title","labels":["2023","2024","2025"],"values":[12,18,25]}',
      '```',
    ].join('\n'),
    icon: BarChart3,
  },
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
    </div>
  );
}
