import { useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import logo from '@/assets/images/logo.png';
import closeIcon from '@/assets/images/nutx.svg';
import dowload from '@/assets/images/dowload.svg';
import clockIcon from '@/assets/images/Vector_oclock.svg';
import { parseWritingFeedback } from '../../utils/writingFeedback';
import { normalizeHtmlMediaSources } from '../../utils/readingTest';
import '../TestLayout.css';
import './WritingFeedbackResult.css';

const SCORE_ITEMS = [
  { key: 'overall', label: 'Overall', color: '#2563eb', tone: 'primary' },
  { key: 'task_response', label: 'TA', color: '#06b6d4' },
  { key: 'coherence_cohesion', label: 'CC', color: '#9333ea' },
  { key: 'lexical_resource', label: 'LR', color: '#65c932' },
  { key: 'grammatical_range', label: 'GA', color: '#f06423' }
];

const ROUNDING_NOTE =
  'Điểm từng kỹ năng sẽ được làm tròn xuống, đối với điểm overall mới được làm tròn lên';
const APPRECIATION_TEXT = 'Highly appreciate your hard work and effort';

const CRITERIA_ITEMS = [
  { key: 'task_response', title: 'Task Response' },
  { key: 'coherence_cohesion', title: 'Coherence and Cohesion' },
  { key: 'lexical_resource', title: 'Lexical Resource' },
  { key: 'grammatical_range', title: 'Grammatical Range and Accuracy' }
];

const EMPTY_TASK = {
  id: 'empty',
  key: 'empty',
  label: 'Writing',
  prompt: '',
  promptHtml: '',
  text: 'Chưa có nội dung bài viết.',
  scores: {},
  teacherNote: '',
  criteria: [],
  details: []
};

const stripHtml = (value) => {
  if (Array.isArray(value)) {
    return value.map(stripHtml).filter(Boolean).join(', ');
  }

  return String(value ?? '')
    .replace(/<br\s*\/?>/gi, '\n')
    .replace(/<\/(p|div|li|h[1-6])>/gi, '\n')
    .replace(/<[^>]*>/g, ' ')
    .replace(/&nbsp;/g, ' ')
    .replace(/&amp;/g, '&')
    .replace(/&lt;/g, '<')
    .replace(/&gt;/g, '>')
    .replace(/[ \t]+\n/g, '\n')
    .replace(/\n{3,}/g, '\n\n')
    .trim();
};

const escapeHtml = (value) =>
  String(value ?? '')
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

const hasHtmlTags = (value = '') => /<[a-z][\s\S]*>/i.test(value);

const textToHtml = (value = '') =>
  String(value || '')
    .split(/\n{2,}/)
    .map((paragraph) => paragraph.trim())
    .filter(Boolean)
    .map((paragraph) => `<p>${escapeHtml(paragraph).replace(/\n/g, '<br />')}</p>`)
    .join('');

const formatPromptHtml = (value) => {
  const source = String(value ?? '').trim();

  if (!source) return '';

  const html = hasHtmlTags(source) ? source : textToHtml(source);

  return normalizeHtmlMediaSources(html);
};

const getResultTitle = (result) =>
  result?.test?.name || result?.skill?.name || result?.section?.title || 'Writing Test';

const formatTime = (seconds = 0) => {
  const safeSeconds = Math.max(0, Number(seconds) || 0);
  const hours = Math.floor(safeSeconds / 3600);
  const minutes = Math.floor((safeSeconds % 3600) / 60);
  const remainingSeconds = safeSeconds % 60;

  return `${hours.toString().padStart(2, '0')}:${minutes
    .toString()
    .padStart(2, '0')}:${remainingSeconds.toString().padStart(2, '0')}`;
};

const formatDurationVi = (seconds = 0) => {
  const safeSeconds = Math.max(0, Number(seconds) || 0);
  const hours = Math.floor(safeSeconds / 3600);
  const minutes = Math.floor((safeSeconds % 3600) / 60);
  const remainingSeconds = safeSeconds % 60;

  return `${hours.toString().padStart(2, '0')} giờ ${minutes
    .toString()
    .padStart(2, '0')} phút ${remainingSeconds.toString().padStart(2, '0')} giây`;
};

const formatDateTime = (value) => {
  if (!value) return '';

  const date = new Date(value);
  if (Number.isNaN(date.getTime())) return '';

  return new Intl.DateTimeFormat('vi-VN', {
    day: '2-digit',
    month: '2-digit',
    year: 'numeric',
    hour: '2-digit',
    minute: '2-digit',
    hour12: false
  }).format(date);
};

const formatBand = (score) => {
  if (score === null || score === undefined || score === '') return '-';

  const numericScore = Number(score);

  return Number.isFinite(numericScore) ? numericScore.toFixed(1) : '-';
};

const getScoreDegrees = (score) => {
  if (score === null || score === undefined || score === '') return '0deg';

  const numericScore = Number(score);
  if (!Number.isFinite(numericScore)) return '0deg';

  return `${Math.max(0, Math.min(9, numericScore)) * 40}deg`;
};

const inferTaskNumber = (label = '', fallback = 1) => {
  if (/task\s*2|part\s*2|essay|250\s+words/i.test(label)) return 2;
  if (/task\s*1|part\s*1|chart|map|process|150\s+words/i.test(label)) return 1;

  return fallback >= 2 ? 2 : 1;
};

const formatTaskTitle = (label = '', taskNumber = 1) => {
  if (/task\s*[12]/i.test(label)) return label;

  return `Writing Task ${taskNumber}`;
};

const getWritingEntries = (result) => {
  const seen = new Set();

  return (result?.answers || [])
    .map((answer, index) => {
      const text = stripHtml(answer?.user_answer);
      const key = answer?.section_id
        ? `section:${answer.section_id}`
        : `question:${answer?.question_id || index}`;

      if (!text || seen.has(key)) {
        return null;
      }

      seen.add(key);
      const taskNumber = inferTaskNumber(answer?.part || '', index + 1);

      return {
        id: key,
        key,
        label: formatTaskTitle(answer?.part || '', taskNumber),
        taskNumber,
        prompt: stripHtml(answer?.prompt || answer?.question_prompt || ''),
        promptHtml: formatPromptHtml(
          answer?.prompt_html || answer?.prompt || answer?.question_prompt || ''
        ),
        text
      };
    })
    .filter(Boolean);
};

const normalizeCriteria = (task) => {
  const criteria = Array.isArray(task?.criteria) ? task.criteria : [];

  return CRITERIA_ITEMS.map((item) => ({
    ...item,
    ...(criteria.find((criterion) => criterion?.key === item.key) || {})
  })).filter(
    (item) =>
      String(item.strengths || '').trim() !== '' ||
      String(item.weaknesses || '').trim() !== '' ||
      (item.score !== null && item.score !== undefined)
  );
};

const normalizeDetails = (task) =>
  (Array.isArray(task?.details) ? task.details : [])
    .map((detail) => ({
      original: stripHtml(detail?.original),
      explanation: stripHtml(detail?.explanation),
      correction: stripHtml(detail?.correction)
    }))
    .filter((detail) => detail.original || detail.explanation || detail.correction);

const splitParagraphs = (text) =>
  String(text || '')
    .split(/\n{2,}/)
    .map((paragraph) => paragraph.trim())
    .filter(Boolean);

const getTaskPromptHtml = (task, entry = {}) => {
  const savedPromptHtml = task?.prompt_html || '';
  const savedPrompt = task?.prompt || '';

  if (savedPromptHtml) {
    return formatPromptHtml(savedPromptHtml);
  }

  if (hasHtmlTags(savedPrompt)) {
    return formatPromptHtml(savedPrompt);
  }

  return entry.promptHtml || formatPromptHtml(savedPrompt) || formatPromptHtml(entry.prompt);
};

const normalizeWritingTasks = (result, feedback) => {
  const entries = getWritingEntries(result);
  const savedTasks = Array.isArray(feedback?.tasks) ? feedback.tasks : [];

  if (savedTasks.length > 0) {
    return savedTasks.map((task, index) => {
      const entry = entries.find((item) => item.key === task?.key) || entries[index] || {};
      const taskNumber = Number(task?.task_number || entry.taskNumber || index + 1);

      return {
        key: task?.key || entry.key || `task:${index + 1}`,
        label: task?.title || entry.label || `Writing Task ${taskNumber}`,
        taskNumber,
        prompt: stripHtml(task?.prompt) || entry.prompt || '',
        promptHtml: getTaskPromptHtml(task, entry),
        text: stripHtml(task?.answer) || entry.text || '',
        scores: task?.scores || {},
        rawTaskScore: task?.raw_task_score ?? task?.scores?.raw_task_score ?? null,
        roundedTaskScore: task?.rounded_task_score ?? task?.scores?.rounded_task_score ?? null,
        teacherNote: task?.teacher_note || '',
        criteria: task?.criteria || [],
        details: task?.details || []
      };
    });
  }

  return entries.map((entry, index) => ({
    ...entry,
    promptHtml: entry.promptHtml || formatPromptHtml(entry.prompt),
    scores: index === 0 ? feedback?.scores || {} : {},
    rawTaskScore: index === 0 ? feedback?.raw_task_score ?? null : null,
    roundedTaskScore: index === 0 ? feedback?.rounded_task_score ?? null : null,
    teacherNote: index === 0 ? feedback?.teacher_note || '' : '',
    criteria: index === 0 ? feedback?.criteria || [] : [],
    details: index === 0 ? feedback?.details || [] : []
  }));
};

const renderHighlightedText = (text, details) => {
  const phrases = details
    .map((detail) => detail.original)
    .filter((phrase) => phrase.length > 8)
    .sort((left, right) => right.length - left.length);

  if (phrases.length === 0) {
    return text;
  }

  const nodes = [];
  const lowerText = text.toLowerCase();
  let cursor = 0;

  while (cursor < text.length) {
    let match = null;

    phrases.forEach((phrase) => {
      const index = lowerText.indexOf(phrase.toLowerCase(), cursor);
      if (index === -1) return;

      if (
        !match ||
        index < match.index ||
        (index === match.index && phrase.length > match.phrase.length)
      ) {
        match = { index, phrase };
      }
    });

    if (!match) {
      nodes.push(text.slice(cursor));
      break;
    }

    if (match.index > cursor) {
      nodes.push(text.slice(cursor, match.index));
    }

    nodes.push(
      <mark className="writing-feedback__essay-highlight" key={`${match.index}-${match.phrase}`}>
        {text.slice(match.index, match.index + match.phrase.length)}
      </mark>
    );
    cursor = match.index + match.phrase.length;
  }

  return nodes;
};

const getTaskOverallScore = (task) =>
  task?.roundedTaskScore ??
  task?.rounded_task_score ??
  task?.scores?.rounded_task_score ??
  task?.scores?.overall ??
  task?.scores?.task_score;

const getOverallScore = (feedback, result) =>
  feedback?.overall_score ?? feedback?.scores?.overall ?? result?.score ?? null;

const getTaskDisplayScores = (task, feedback, result) => ({
  ...(task?.scores || {}),
  overall: getTaskOverallScore(task) ?? getOverallScore(feedback, result)
});

const normalizePdfText = (value) =>
  stripHtml(value)
    .normalize('NFD')
    .replace(/[\u0300-\u036f]/g, '')
    .replace(/[^\x20-\x7E]/g, '')
    .trim();

const appendPdfSection = (lines, title, body) => {
  const content = normalizePdfText(body);

  if (!content) return;

  lines.push(title);
  content.split(/\n+/).forEach((line) => lines.push(line));
  lines.push('');
};

const buildWritingReportLines = ({ completedAt, feedback, overallScore, result, tasks }) => {
  const lines = [
    'IELTS Writing Report',
    getResultTitle(result),
    completedAt ? `Completed at: ${completedAt}` : '',
    `Overall score: ${formatBand(overallScore)}`,
    ''
  ].filter(Boolean);

  const teacherNote = stripHtml(feedback?.teacher_note);
  if (teacherNote) {
    appendPdfSection(lines, 'Teacher note:', teacherNote);
  }

  tasks.forEach((task, index) => {
    const taskNumber = task.taskNumber || index + 1;
    const scores = getTaskDisplayScores(task, feedback, result);

    lines.push(`Writing Task ${taskNumber}`);
    lines.push(
      `Band: ${formatBand(scores.overall)} | TA/TR: ${formatBand(
        scores.task_response
      )} | CC: ${formatBand(scores.coherence_cohesion)} | LR: ${formatBand(
        scores.lexical_resource
      )} | GA: ${formatBand(scores.grammatical_range)}`
    );
    lines.push('');

    appendPdfSection(lines, 'Prompt:', task.prompt || stripHtml(task.promptHtml));
    appendPdfSection(lines, 'Student answer:', task.text);

    const criteria = normalizeCriteria(task);
    if (criteria.length > 0) {
      lines.push('Teacher feedback:');
      criteria.forEach((criterion) => {
        lines.push(`- ${normalizePdfText(criterion.title)}`);
        if (criterion.strengths) lines.push(`  Strengths: ${normalizePdfText(criterion.strengths)}`);
        if (criterion.weaknesses) lines.push(`  Weaknesses: ${normalizePdfText(criterion.weaknesses)}`);
      });
      lines.push('');
    }

    const details = normalizeDetails(task);
    if (details.length > 0) {
      lines.push('Detail corrections:');
      details.forEach((detail, detailIndex) => {
        lines.push(`${detailIndex + 1}. ${normalizePdfText(detail.original)}`);
        if (detail.explanation) lines.push(`   Explanation: ${normalizePdfText(detail.explanation)}`);
        if (detail.correction) lines.push(`   Correction: ${normalizePdfText(detail.correction)}`);
      });
      lines.push('');
    }
  });

  return lines;
};

const escapePdfString = (value) =>
  normalizePdfText(value)
    .replace(/\\/g, '\\\\')
    .replace(/\(/g, '\\(')
    .replace(/\)/g, '\\)');

const createWritingReportPdfBlob = (lines) => {
  const pageWidth = 595;
  const pageHeight = 842;
  const marginX = 48;
  const startY = 794;
  const lineHeight = 15;
  const maxLinesPerPage = 48;
  const pages = [];

  for (let index = 0; index < lines.length; index += maxLinesPerPage) {
    pages.push(lines.slice(index, index + maxLinesPerPage));
  }

  const objects = [
    '<< /Type /Catalog /Pages 2 0 R >>',
    `<< /Type /Pages /Kids [${pages.map((_, index) => `${3 + index * 2} 0 R`).join(' ')}] /Count ${pages.length} >>`
  ];

  pages.forEach((pageLines, index) => {
    const pageObjectNumber = 3 + index * 2;
    const contentObjectNumber = pageObjectNumber + 1;
    const stream = [
      'BT',
      '/F1 10 Tf',
      `${marginX} ${startY} Td`,
      ...pageLines.flatMap((line, lineIndex) => [
        lineIndex === 0 ? '' : `0 -${lineHeight} Td`,
        `(${escapePdfString(line)}) Tj`
      ]).filter(Boolean),
      'ET'
    ].join('\n');

    objects.push(
      `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 ${pageWidth} ${pageHeight}] /Resources << /Font << /F1 << /Type /Font /Subtype /Type1 /BaseFont /Helvetica >> >> >> /Contents ${contentObjectNumber} 0 R >>`
    );
    objects.push(`<< /Length ${stream.length} >>\nstream\n${stream}\nendstream`);
  });

  let pdf = '%PDF-1.4\n';
  const offsets = [0];

  objects.forEach((object, index) => {
    offsets.push(pdf.length);
    pdf += `${index + 1} 0 obj\n${object}\nendobj\n`;
  });

  const xrefStart = pdf.length;
  pdf += `xref\n0 ${objects.length + 1}\n0000000000 65535 f \n`;
  offsets.slice(1).forEach((offset) => {
    pdf += `${offset.toString().padStart(10, '0')} 00000 n \n`;
  });
  pdf += `trailer\n<< /Size ${objects.length + 1} /Root 1 0 R >>\nstartxref\n${xrefStart}\n%%EOF`;

  return new Blob([pdf], { type: 'application/pdf' });
};

const formatFileSize = (bytes = 0) => {
  const safeBytes = Math.max(0, Number(bytes) || 0);

  if (safeBytes < 1024) {
    return `${safeBytes} B`;
  }

  const kilobytes = safeBytes / 1024;
  if (kilobytes < 1024) {
    return `${kilobytes >= 10 ? kilobytes.toFixed(0) : kilobytes.toFixed(1)} KB`;
  }

  const megabytes = kilobytes / 1024;

  return `${megabytes >= 10 ? megabytes.toFixed(0) : megabytes.toFixed(1)} MB`;
};

const downloadBlob = (blob, fileName) => {
  const url = URL.createObjectURL(blob);
  const link = document.createElement('a');

  link.href = url;
  link.download = fileName;
  document.body.appendChild(link);
  link.click();
  link.remove();
  window.setTimeout(() => URL.revokeObjectURL(url), 1000);
};

const getReportFileName = (result) => {
  const sourceDate = new Date(result?.graded_at || result?.created_at || Date.now());
  const datePart = Number.isNaN(sourceDate.getTime())
    ? 'writing'
    : [
        sourceDate.getDate().toString().padStart(2, '0'),
        (sourceDate.getMonth() + 1).toString().padStart(2, '0'),
        sourceDate.getFullYear()
      ].join('');

  return `IELTS_Writing_Report_${datePart}.pdf`;
};

const ScoreCard = ({ item, score }) => (
  <div
    className={`writing-feedback__score-card ${
      item.tone === 'primary' ? 'writing-feedback__score-card--primary' : ''
    }`}
  >
    <div
      className="writing-feedback__score-ring"
      style={{
        '--score-color': item.color,
        '--score-degrees': getScoreDegrees(score)
      }}
      aria-hidden="true"
    >
      <span />
    </div>
    <div className="writing-feedback__score-copy">
      <span>{item.label}</span>
      <strong>{formatBand(score)}</strong>
    </div>
  </div>
);

const AccordionHeader = ({ index, title, open, onClick }) => (
  <button type="button" className="writing-feedback__accordion-header" onClick={onClick}>
    <span>{index}. {title}</span>
    <span
      className={`writing-feedback__accordion-icon ${
        open ? 'writing-feedback__accordion-icon--open' : ''
      }`}
      aria-hidden="true"
    />
  </button>
);

const DownloadReportModal = ({
  fileName,
  fileSizeLabel,
  isSuccess,
  overallScore,
  onClose,
  onDownload
}) => (
  <div className="writing-feedback__download-backdrop" role="presentation">
    <section
      className={`writing-feedback__download-modal ${isSuccess ? 'is-success' : ''}`}
      role="dialog"
      aria-modal="true"
      aria-label="Tải xuống báo cáo bài làm Writing"
    >
      <button
        type="button"
        className="writing-feedback__download-close"
        aria-label="Đóng"
        onClick={onClose}
      >
        ×
      </button>
      <div className="writing-feedback__download-file-icon" aria-hidden="true">
        <svg width="28" height="28" viewBox="0 0 28 28" fill="none">
          <path
            d="M17.5 2.333H7a2.333 2.333 0 0 0-2.333 2.333v18.667A2.333 2.333 0 0 0 7 25.667h14a2.333 2.333 0 0 0 2.333-2.334V8.167L17.5 2.333Z"
            stroke="currentColor"
            strokeWidth="1.75"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
          <path
            d="M16.333 2.333V7a2.333 2.333 0 0 0 2.334 2.333h4.666"
            stroke="currentColor"
            strokeWidth="1.75"
            strokeLinecap="round"
            strokeLinejoin="round"
          />
          <path d="M11.667 10.5H9.333" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
          <path d="M18.667 15.167H9.333" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
          <path d="M18.667 19.833H9.333" stroke="currentColor" strokeWidth="1.75" strokeLinecap="round" />
        </svg>
        <span>PDF</span>
      </div>
      <h3>Báo cáo bài làm Writing</h3>
      <p className="writing-feedback__download-name">{fileName}</p>
      <p className="writing-feedback__download-meta">
        <span>Tổng điểm</span>
        <strong>{formatBand(overallScore)}</strong>
        <span>•</span>
        <span>{fileSizeLabel}</span>
      </p>
      <div className="writing-feedback__download-divider" />
      <p
        className={`writing-feedback__download-state ${
          isSuccess ? 'writing-feedback__download-state--success' : ''
        }`}
      >
        {isSuccess ? 'Tải xuống thành công!' : 'File sẽ được tải về thiết bị của bạn'}
      </p>
      <div className="writing-feedback__download-actions">
        <button
          type="button"
          className={`writing-feedback__download-primary ${isSuccess ? 'is-success' : ''}`}
          onClick={isSuccess ? onClose : onDownload}
        >
          {isSuccess ? 'Đã tải xuống' : 'Tải xuống bài làm'}
        </button>
        <button type="button" className="writing-feedback__download-secondary" onClick={onClose}>
          {isSuccess ? 'Đóng' : 'Hủy'}
        </button>
      </div>
    </section>
  </div>
);

const WritingSummaryCard = ({ tasks, feedback, result }) => {
  const [downloadState, setDownloadState] = useState(null);
  const overallScore = getOverallScore(feedback, result);
  const completedAt = formatDateTime(result?.created_at || result?.graded_at || feedback?.graded_at);
  const reportFileName = getReportFileName(result);
  const isDownloadSuccess = downloadState === 'success';
  const reportLines = useMemo(
    () =>
      buildWritingReportLines({
        completedAt,
        feedback,
        overallScore,
        result,
        tasks
      }),
    [completedAt, feedback, overallScore, result, tasks]
  );
  const reportBlob = useMemo(() => createWritingReportPdfBlob(reportLines), [reportLines]);
  const reportFileSizeLabel = formatFileSize(reportBlob.size);
  const handleDownloadReport = () => {
    downloadBlob(reportBlob, reportFileName);
    setDownloadState('success');
  };

  return (
    <section className="writing-feedback__summary-card">
      <div className="writing-feedback__completion-copy">
        {completedAt && (
          <p>
            Hoàn thành lúc: <strong>{completedAt}</strong>
          </p>
        )}
        <p>
          Chúc mừng bạn đã hoàn thành bài thi trong{' '}
          <strong className="writing-feedback__duration-pill">
            {formatDurationVi(result?.time_spent)}
          </strong>
          !
        </p>
      </div>

      <div className="writing-feedback__summary-panel">
        <div className="writing-feedback__summary-heading">
          <h2>Kết quả Writing tổng hợp</h2>
          <span />
        </div>
        <div className="writing-feedback__summary-grid">
          <div className="writing-feedback__summary-score">
            <div className="writing-feedback__overall-chart">
              <div
                className="writing-feedback__overall-ring"
                style={{ '--score-degrees': getScoreDegrees(overallScore) }}
                aria-hidden="true"
              >
                <span>
                  <em>Điểm</em>
                  <strong>{formatBand(overallScore)}</strong>
                </span>
              </div>
            </div>
            <div className="writing-feedback__summary-breakdown">
              <p>Điểm từng phần</p>
              {tasks.map((task, index) => (
                <div className="writing-feedback__summary-row" key={`${task.key}-summary`}>
                  <span>Writing Task {task.taskNumber || index + 1}</span>
                  <strong>{formatBand(getTaskOverallScore(task))}</strong>
                </div>
              ))}
              <div className="writing-feedback__summary-row writing-feedback__summary-row--total">
                <span>Điểm Writing tổng</span>
                <strong>{formatBand(overallScore)}</strong>
              </div>
            </div>
          </div>

          <aside className="writing-feedback__formula-card" aria-label="Công thức tính điểm">
            <h3>Công thức tính điểm</h3>
            <div className="writing-feedback__formula-list">
              <p>Điểm Task 1 = (tiêu chí 1 + 2 + 3 + 4) / 4</p>
              <p>Điểm Task 2 = (tiêu chí 1 + 2 + 3 + 4) / 4</p>
              <p>Điểm Writing tổng = (Task 1 + Task 2 × 2) / 3</p>
            </div>
            <p className="writing-feedback__formula-note">* {ROUNDING_NOTE}</p>
          </aside>
        </div>

        <div className="writing-feedback__summary-divider" />
        <p className="writing-feedback__summary-message">{APPRECIATION_TEXT} 🎉</p>
        <div className="writing-feedback__summary-actions">
          <button
          type="button"
          className="writing-feedback__summary-download"
          onClick={() => setDownloadState('confirm')}
        >
          <img className='writing-feedback__summary-download-icon' src={dowload} alt="tải xuống" />
          Tải xuống bài làm
        </button>
        </div>
      </div>

      {downloadState && (
        <DownloadReportModal
          fileName={reportFileName}
          fileSizeLabel={reportFileSizeLabel}
          isSuccess={isDownloadSuccess}
          overallScore={overallScore}
          onClose={() => setDownloadState(null)}
          onDownload={handleDownloadReport}
        />
      )}
    </section>
  );
};

const WritingTaskFeedbackSection = ({
  task,
  index,
  feedback,
  result,
  openSections,
  activeDetailIndex,
  onSelectDetail,
  onToggleSection
}) => {
  const details = normalizeDetails(task);
  const criteria = normalizeCriteria(task);
  const scores = getTaskDisplayScores(task, feedback, result);
  const highlightedDetails =
    activeDetailIndex === null || !details[activeDetailIndex]
      ? []
      : [details[activeDetailIndex]];
  const taskNumber = task.taskNumber || index + 1;

  return (
    <section
      className="writing-feedback__task-section"
      id={`writing-feedback-task-${taskNumber}`}
    >
      <h2 className="writing-feedback__task-heading">Writing Task {taskNumber}</h2>

      <section className="writing-feedback__score-note">
        <p>{ROUNDING_NOTE}</p>
        <p>{APPRECIATION_TEXT}</p>
      </section>

      <section className="writing-feedback__scores" aria-label={`Writing Task ${taskNumber} band scores`}>
        {SCORE_ITEMS.map((item) => (
          <ScoreCard key={item.key} item={item} score={scores[item.key]} />
        ))}
      </section>

      <section className="writing-feedback__body">
        <article className="writing-feedback__essay-panel">
          <div className="writing-feedback__essay">
            {task.promptHtml && (
              <div
                className="writing-feedback__prompt-card"
                dangerouslySetInnerHTML={{ __html: task.promptHtml }}
              />
            )}

            {splitParagraphs(task.text).map((paragraph, paragraphIndex) => (
              <p key={`${task.key}-${paragraphIndex}`}>
                {renderHighlightedText(paragraph, highlightedDetails)}
              </p>
            ))}
          </div>
        </article>

        <aside className="writing-feedback__review-panel">
          <section className="writing-feedback__accordion">
            <AccordionHeader
              index={1}
              title="Overall"
              open={openSections.overall}
              onClick={() => onToggleSection('overall')}
            />
            {openSections.overall && (
              <div className="writing-feedback__accordion-content">
                {task.teacherNote && (
                  <div className="writing-feedback__task-note">
                    {task.teacherNote}
                  </div>
                )}
                {criteria.map((criterion) => (
                  <div className="writing-feedback__criterion-card" key={criterion.key}>
                    <h3>{criterion.title}</h3>
                    <ul>
                      {criterion.strengths && (
                        <li>
                          <strong className="writing-feedback__positive">Điểm mạnh: </strong>
                          {criterion.strengths}
                        </li>
                      )}
                      {criterion.weaknesses && (
                        <li>
                          <strong className="writing-feedback__negative">Điểm yếu: </strong>
                          {criterion.weaknesses}
                        </li>
                      )}
                    </ul>
                  </div>
                ))}
              </div>
            )}
          </section>

          <section className="writing-feedback__accordion">
            <AccordionHeader
              index={2}
              title="Detail"
              open={openSections.detail}
              onClick={() => onToggleSection('detail')}
            />
            {openSections.detail && (
              <div className="writing-feedback__detail-list">
                {details.map((detail, detailIndex) => (
                  <button
                    type="button"
                    className={`writing-feedback__detail-card ${
                      detailIndex === activeDetailIndex ? 'is-active' : ''
                    }`}
                    key={`${detail.original}-${detailIndex}`}
                    onClick={() => onSelectDetail(task.key, detailIndex)}
                  >
                    {detail.original && <span>{detail.original}</span>}
                    <ul>
                      {detail.explanation && (
                        <li>
                          <strong>Giải thích:</strong> {detail.explanation}
                        </li>
                      )}
                      {detail.correction && (
                        <li>
                          <strong>Cách sửa:</strong> {detail.correction}
                        </li>
                      )}
                    </ul>
                  </button>
                ))}
              </div>
            )}
          </section>
        </aside>
      </section>
    </section>
  );
};

const WritingFeedbackResult = ({ result }) => {
  const navigate = useNavigate();
  const feedback = useMemo(() => parseWritingFeedback(result?.writing_feedback) || {}, [result]);
  const tasks = useMemo(() => normalizeWritingTasks(result, feedback), [result, feedback]);
  const displayTasks = tasks.length > 0 ? tasks : [EMPTY_TASK];
  const [activeTaskIndex, setActiveTaskIndex] = useState(0);
  const [activeDetailByTask, setActiveDetailByTask] = useState({});
  const [openSections, setOpenSections] = useState({ overall: true, detail: true });

  const toggleSection = (section) => {
    setOpenSections((current) => ({
      ...current,
      [section]: !current[section]
    }));
  };

  const handleSelectDetail = (taskKey, detailIndex) => {
    setActiveDetailByTask((current) => ({
      ...current,
      [taskKey]: detailIndex
    }));
  };

  const handleFooterTaskClick = (task, index) => {
    const taskNumber = task.taskNumber || index + 1;

    setActiveTaskIndex(index);
    document
      .getElementById(`writing-feedback-task-${taskNumber}`)
      ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  return (
    <div className="writing-feedback">
      <header className="test-layout__header" style={{ '--font-size': 'normal' }}>
        <button className="test-layout__close" type="button" onClick={() => navigate(-1)}>
          <img src={closeIcon} alt="" />
        </button>
        <div className="test-layout__header-info">
          <img src={logo} alt="OWL IELTS" className="test-layout__logo" />
          <div className="test-layout__header-text">
            <div className="test-layout__header-label">Làm bài writing</div>
            <div className="test-layout__header-name">{getResultTitle(result)}</div>
          </div>
        </div>
        <div className="test-layout__header-right">
          <div className="test-layout__timer">
            <img src={clockIcon} alt="" />
            <span>{formatTime(result?.time_spent)}</span>
          </div>
        </div>
      </header>

      <main className="writing-feedback__main">
        <WritingSummaryCard tasks={displayTasks} feedback={feedback} result={result} />

        {displayTasks.map((task, index) => (
          <WritingTaskFeedbackSection
            activeDetailIndex={activeDetailByTask[task.key] ?? null}
            feedback={feedback}
            index={index}
            key={task.key}
            onSelectDetail={handleSelectDetail}
            onToggleSection={toggleSection}
            openSections={openSections}
            result={result}
            task={task}
          />
        ))}
      </main>

      {displayTasks.length > 1 && (
        <footer className="test-layout__footer writing-feedback__pager">
          <div>
            <div className="test-layout__question-numbers writing-feedback__footer-tasks" aria-label="Writing tasks">
              {displayTasks.map((task, index) => (
                <button
                  type="button"
                  key={`${task.key}-task-footer`}
                  className={`test-layout__question-number-item ${
                    index === activeTaskIndex ? 'answered' : ''
                  }`}
                  title={task.label}
                  aria-label={task.label}
                  onClick={() => handleFooterTaskClick(task, index)}
                >
                  {task.taskNumber || index + 1}
                </button>
              ))}
            </div>
          </div>
        </footer>
      )}
    </div>
  );
};

export default WritingFeedbackResult;
