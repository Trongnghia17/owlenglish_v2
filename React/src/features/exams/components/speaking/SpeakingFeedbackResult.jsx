import { useMemo, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import logo from '@/assets/images/logo.png';
import closeIcon from '@/assets/images/nutx.svg';
import clockIcon from '@/assets/images/Vector_oclock.svg';
import dowload from '@/assets/images/dowload.svg';
import {
  SPEAKING_CRITERIA_ITEMS,
  parseSpeakingFeedback
} from '../../utils/speakingFeedback';
import { normalizeHtmlMediaSources } from '../../utils/readingTest';
import '../TestLayout.css';
import '../writing/WritingFeedbackResult.css';
import './SpeakingFeedbackResult.css';

const SPEAKING_SCORE_COLORS = {
  overall: '#2563eb',
  vocabulary: '#6920e0',
  grammar: '#2563eb',
  pronunciation: '#10b981',
  fluency: '#facc15'
};

const SCORE_ITEMS = [
  { key: 'overall', label: 'Overall', color: SPEAKING_SCORE_COLORS.overall, tone: 'primary' },
  ...SPEAKING_CRITERIA_ITEMS.map((item) => ({
    ...item,
    color: SPEAKING_SCORE_COLORS[item.key] || item.color
  }))
];

const ROUNDING_NOTE =
  'Điểm từng kỹ năng sẽ được làm tròn xuống, đối với điểm overall mới được làm tròn lên';
const APPRECIATION_TEXT = 'Highly appreciate your hard work and effort';

const EMPTY_PART = {
  id: 'empty',
  key: 'empty',
  label: 'Speaking Task 1',
  partNumber: 1,
  prompt: '',
  promptHtml: '',
  transcript: 'Chưa có transcript bài nói.',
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
  result?.test?.name || result?.skill?.name || result?.section?.title || 'Speaking Test';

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

const inferPartNumber = (label = '', fallback = 1) => {
  const match = String(label || '').match(/\b(?:task|part)\s*(\d+)\b/i);

  return match ? Number(match[1]) : fallback;
};

const formatPartTitle = (label = '', partNumber = 1) => {
  if (/speaking\s*(task|part)\s*\d+/i.test(label)) return label;

  return `Speaking Task ${partNumber}`;
};

const answerStatusText = (answer) => {
  const value = stripHtml(answer?.user_answer);

  if (!value) return 'Học sinh chưa nộp audio cho câu này.';
  if (value === 'recorded') return 'Học sinh đã ghi âm câu trả lời.';
  if (value.startsWith('uploaded:')) return `Học sinh đã tải lên file ${value.replace('uploaded:', '')}.`;

  return value;
};

const isSubmittedAudioMarker = (value = '') => {
  const text = stripHtml(value);

  return text === 'recorded' || text.startsWith('uploaded:');
};

const prefixQuestionNumber = (number, text) => {
  const cleanText = stripHtml(text);

  if (!cleanText) return '';
  if (/^\d+\s*[.)]\s+/.test(cleanText)) return cleanText;

  return `${number}. ${cleanText}`;
};

const stripLeadingQuestionNumber = (value = '') =>
  stripHtml(value)
    .replace(/^\s*\d+\s*[.)]\s*/, '')
    .trim();

const parseNumberedBlocks = (value = '') => {
  const text = stripHtml(value)
    .replace(/\r/g, '')
    .replace(/[ \t]+\n/g, '\n')
    .trim();

  if (!text) return [];

  const starts = [];
  const pattern = /(^|\n|\s)(\d{1,2})\s*[.)]\s+/g;
  let match = pattern.exec(text);

  while (match) {
    starts.push({
      number: Number(match[2]),
      start: match.index + match[1].length,
      contentStart: pattern.lastIndex
    });
    match = pattern.exec(text);
  }

  if (starts.length === 0 || starts[0].start > 2) {
    return [];
  }

  return starts
    .map((item, index) => ({
      number: item.number,
      text: text.slice(item.contentStart, starts[index + 1]?.start ?? text.length).trim()
    }))
    .filter((item) => item.text);
};

const getAnswerPrompt = (answer) =>
  answer?.prompt_html || answer?.prompt || answer?.question_prompt || '';

const getQuestionTranscript = (answer) => {
  const transcript = stripHtml(answer?.question_transcript || '');

  if (transcript) return transcript;

  const userAnswer = stripHtml(answer?.user_answer);

  return userAnswer && !isSubmittedAudioMarker(userAnswer) ? userAnswer : '';
};

const getPartTranscript = (answer) =>
  stripHtml(answer?.part_transcript || answer?.transcript || '');

const normalizeComparableText = (value) =>
  stripHtml(value)
    .toLowerCase()
    .replace(/\s+/g, ' ')
    .trim();

const isSavedFeedbackForCurrentPrompt = (part, entry = {}) => {
  const currentPrompt = normalizeComparableText(entry.prompt);
  const savedPrompt = normalizeComparableText(part?.prompt_html || part?.prompt);

  return !currentPrompt || !savedPrompt || currentPrompt === savedPrompt;
};

const getSpeakingEntries = (result) => {
  const answers = Array.isArray(result?.answers) ? result.answers : [];
  const entriesByKey = new Map();

  answers.forEach((answer, index) => {
    const partNumber = inferPartNumber(answer?.part || '', entriesByKey.size + 1);
    const key = answer?.section_id ? `section:${answer.section_id}` : `part:${partNumber}`;
    const entry = entriesByKey.get(key) || {
      key,
      label: formatPartTitle(answer?.part || '', partNumber),
      partNumber,
      prompts: [],
      transcriptLines: [],
      fallbackTranscriptLines: [],
      questionItems: [],
      partTranscript: ''
    };
    const questionNumber = answer?.question_number || entry.prompts.length + 1;
    const prompt = stripHtml(getAnswerPrompt(answer));
    const questionTranscript = getQuestionTranscript(answer);
    const partTranscript = getPartTranscript(answer);

    if (prompt) {
      entry.prompts.push(prefixQuestionNumber(questionNumber || index + 1, prompt));
    }

    if (partTranscript) {
      entry.partTranscript = partTranscript;
    }

    if (questionTranscript) {
      entry.transcriptLines.push(prefixQuestionNumber(questionNumber, questionTranscript));
    } else {
      entry.fallbackTranscriptLines.push(prefixQuestionNumber(questionNumber, answerStatusText(answer)));
    }

    entry.questionItems.push({
      number: questionNumber,
      prompt,
      transcript: questionTranscript,
      fallbackTranscript: answerStatusText(answer)
    });

    entriesByKey.set(key, entry);
  });

  return Array.from(entriesByKey.values()).map((entry) => ({
    ...entry,
    prompt: Array.from(new Set(entry.prompts)).join('\n'),
    promptHtml: formatPromptHtml(Array.from(new Set(entry.prompts)).join('\n')),
    transcript: entry.transcriptLines.join('\n\n') || entry.partTranscript || entry.fallbackTranscriptLines.join('\n\n'),
    hasCurrentTranscript: entry.transcriptLines.length > 0 || Boolean(entry.partTranscript)
  }));
};

const getPartPromptHtml = (part, entry = {}) => {
  const savedPromptHtml = part?.prompt_html || '';
  const savedPrompt = part?.prompt || '';

  if (entry.promptHtml) {
    return entry.promptHtml;
  }

  if (savedPromptHtml) {
    return formatPromptHtml(savedPromptHtml);
  }

  if (hasHtmlTags(savedPrompt)) {
    return formatPromptHtml(savedPrompt);
  }

  return entry.promptHtml || formatPromptHtml(savedPrompt) || formatPromptHtml(entry.prompt);
};

const normalizeCriteria = (part) => {
  const criteria = Array.isArray(part?.criteria) ? part.criteria : [];

  return SPEAKING_CRITERIA_ITEMS.map((item) => ({
    ...item,
    ...(criteria.find((criterion) => criterion?.key === item.key) || {})
  })).filter(
    (item) =>
      String(item.strengths || '').trim() !== '' ||
      String(item.weaknesses || '').trim() !== '' ||
      (item.score !== null && item.score !== undefined)
  );
};

const normalizeDetails = (part) =>
  (Array.isArray(part?.details) ? part.details : [])
    .map((detail) => ({
      original: stripHtml(detail?.original),
      explanation: stripHtml(detail?.explanation),
      correction: stripHtml(detail?.correction)
    }))
    .filter((detail) => detail.original || detail.explanation || detail.correction);

const normalizeSpeakingParts = (result, feedback) => {
  const entries = getSpeakingEntries(result);
  const savedParts = Array.isArray(feedback?.parts) ? feedback.parts : [];

  if (savedParts.length > 0) {
    return savedParts.map((part, index) => {
      const partNumber = Number(part?.part_number || part?.part || index + 1);
      const entry =
        entries.find((item) => item.partNumber === partNumber || item.key === part?.key) ||
        entries[index] ||
        {};
      const savedTranscript = stripHtml(part?.transcript || part?.answer);
      const canUseSavedTranscript = isSavedFeedbackForCurrentPrompt(part, entry);

      return {
        key: part?.key || entry.key || `part:${partNumber}`,
        label: part?.title || entry.label || `Speaking Task ${partNumber}`,
        partNumber,
        prompt: entry.prompt || stripHtml(part?.prompt) || '',
        promptHtml: getPartPromptHtml(part, entry),
        transcript: entry.hasCurrentTranscript
          ? entry.transcript
          : (canUseSavedTranscript ? savedTranscript : '') || entry.transcript || '',
        questionItems: entry.questionItems || part?.question_items || part?.questionItems || [],
        scores: part?.scores || {},
        rawPartScore: part?.raw_part_score ?? part?.scores?.raw_part_score ?? null,
        roundedPartScore: part?.rounded_part_score ?? part?.scores?.rounded_part_score ?? null,
        teacherNote: part?.teacher_note || '',
        criteria: part?.criteria || [],
        details: part?.details || []
      };
    });
  }

  return entries.map((entry, index) => ({
    ...entry,
    scores: index === 0 ? feedback?.scores || {} : {},
    rawPartScore: index === 0 ? feedback?.raw_part_score ?? null : null,
    roundedPartScore: index === 0 ? feedback?.rounded_part_score ?? null : null,
    teacherNote: index === 0 ? feedback?.teacher_note || '' : '',
    criteria: index === 0 ? feedback?.criteria || [] : [],
    details: index === 0 ? feedback?.details || [] : []
  }));
};

const splitParagraphs = (text) =>
  String(text || '')
    .split(/\n{2,}/)
    .map((paragraph) => paragraph.trim())
    .filter(Boolean);

const buildQuestionAnswers = (part) => {
  const promptBlocks = parseNumberedBlocks(part?.prompt || stripHtml(part?.promptHtml));
  const transcriptBlocks = parseNumberedBlocks(part?.transcript);
  const wholeTranscript = stripLeadingQuestionNumber(part?.transcript);
  const transcriptByNumber = new Map(
    transcriptBlocks.map((block) => [block.number, stripLeadingQuestionNumber(block.text)])
  );

  if (promptBlocks.length > 0) {
    return promptBlocks.map((block) => ({
      number: block.number,
      question: stripLeadingQuestionNumber(block.text),
      answer:
        transcriptByNumber.get(block.number) ||
        (transcriptBlocks.length === 0 && block.number === promptBlocks[0]?.number
          ? wholeTranscript
          : '') ||
        (promptBlocks.length === 1 && transcriptBlocks.length === 0
          ? wholeTranscript
          : '')
    }));
  }

  const questionItems = Array.isArray(part?.questionItems) ? part.questionItems : [];
  const normalizedItems = questionItems
    .map((item, index) => ({
      number: item?.number || index + 1,
      question: stripLeadingQuestionNumber(item?.prompt),
      answer: stripLeadingQuestionNumber(item?.transcript || item?.answer || item?.fallbackTranscript)
    }))
    .filter((item) => item.question || item.answer);

  if (normalizedItems.length > 0) {
    return normalizedItems;
  }

  return transcriptBlocks.map((block) => ({
    number: block.number,
    question: '',
    answer: stripLeadingQuestionNumber(block.text)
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

const getPartOverallScore = (part) =>
  part?.roundedPartScore ??
  part?.rounded_part_score ??
  part?.scores?.rounded_part_score ??
  part?.scores?.overall ??
  part?.scores?.part_score;

const getOverallScore = (feedback, result) =>
  feedback?.overall_score ?? feedback?.scores?.overall ?? result?.score ?? null;

const getPartDisplayScores = (part, feedback, result) => ({
  ...(part?.scores || {}),
  overall: getPartOverallScore(part) ?? getOverallScore(feedback, result)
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

const buildSpeakingReportLines = ({ completedAt, feedback, overallScore, parts, result }) => {
  const lines = [
    'IELTS Speaking Report',
    getResultTitle(result),
    completedAt ? `Completed at: ${completedAt}` : '',
    `Overall score: ${formatBand(overallScore)}`,
    ''
  ].filter(Boolean);

  appendPdfSection(lines, 'Teacher note:', feedback?.teacher_note || feedback?.summary_note);

  parts.forEach((part, index) => {
    const partNumber = part.partNumber || index + 1;
    const scores = getPartDisplayScores(part, feedback, result);

    lines.push(`Speaking Part ${partNumber}`);
    lines.push(
      `Band: ${formatBand(scores.overall)} | VC: ${formatBand(scores.vocabulary)} | GM: ${formatBand(
        scores.grammar
      )} | PR: ${formatBand(scores.pronunciation)} | FL: ${formatBand(scores.fluency)}`
    );
    lines.push('');

    appendPdfSection(lines, 'Prompt:', part.prompt || stripHtml(part.promptHtml));
    appendPdfSection(lines, 'Transcript:', part.transcript);

    const criteria = normalizeCriteria(part);
    if (criteria.length > 0) {
      lines.push('Teacher feedback:');
      criteria.forEach((criterion) => {
        lines.push(`- ${normalizePdfText(criterion.title)}`);
        if (criterion.strengths) lines.push(`  Strengths: ${normalizePdfText(criterion.strengths)}`);
        if (criterion.weaknesses) lines.push(`  Weaknesses: ${normalizePdfText(criterion.weaknesses)}`);
      });
      lines.push('');
    }

    const details = normalizeDetails(part);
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

const downloadTextReport = (lines, fileName) => {
  const blob = new Blob([lines.join('\n')], { type: 'text/plain;charset=utf-8' });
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
    ? 'speaking'
    : [
        sourceDate.getDate().toString().padStart(2, '0'),
        (sourceDate.getMonth() + 1).toString().padStart(2, '0'),
        sourceDate.getFullYear()
      ].join('');

  return `IELTS_Speaking_Report_${datePart}.txt`;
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

const SpeakingSummaryCard = ({ feedback, parts, result }) => {
  const overallScore = getOverallScore(feedback, result);
  const completedAt = formatDateTime(result?.created_at || result?.graded_at || feedback?.graded_at);
  const reportLines = useMemo(
    () =>
      buildSpeakingReportLines({
        completedAt,
        feedback,
        overallScore,
        parts,
        result
      }),
    [completedAt, feedback, overallScore, parts, result]
  );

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
          <h2>Kết quả Speaking tổng hợp</h2>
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
              {parts.map((part, index) => (
                <div className="writing-feedback__summary-row" key={`${part.key}-summary`}>
                  <span>Speaking Part {part.partNumber || index + 1}</span>
                  <strong>{formatBand(getPartOverallScore(part))}</strong>
                </div>
              ))}
              <div className="writing-feedback__summary-row writing-feedback__summary-row--total">
                <span>Điểm Speaking tổng</span>
                <strong>{formatBand(overallScore)}</strong>
              </div>
            </div>
          </div>

          <aside className="writing-feedback__formula-card speaking-feedback__owl-card" aria-label="Tiêu chuẩn chấm Speaking">
            <h3>{feedback?.standard_title || 'TIÊU CHUẨN OWL MARK - LEVEL 6.0'}</h3>
            <ul>
              {(Array.isArray(feedback?.summary_notes) && feedback.summary_notes.length > 0
                ? feedback.summary_notes
                : [
                    'Điểm nằm ở cuối cùng, nhưng em nhớ xem các lỗi được chấm cá nhân hóa theo chính bài nói của mình để cải thiện rồi hãy xem điểm sau nha!',
                    'Bài nói này được chia theo từng tiêu chí để em hiểu rõ điểm mạnh và điểm yếu của mình.',
                    'Mục tiêu là cải thiện band điểm dựa vào chính bài nói và transcript của em.'
                  ]
              ).map((note, index) => (
                <li key={`${note}-${index}`}>{note}</li>
              ))}
            </ul>
          </aside>
        </div>

        <div className="writing-feedback__summary-divider" />
        <p className="writing-feedback__summary-message">{APPRECIATION_TEXT}</p>
        <div className="writing-feedback__summary-actions">
          
          <button
          type="button"
          className="writing-feedback__summary-download"
          onClick={() => downloadTextReport(reportLines, getReportFileName(result))}
        >
          <img className='writing-feedback__summary-download-icon' src={dowload} alt="tải xuống" />
          Tải xuống bài làm
        </button>
        </div>
      </div>
    </section>
  );
};

const SpeakingPartFeedbackSection = ({
  activeDetailIndex,
  feedback,
  index,
  onSelectDetail,
  onToggleSection,
  openSections,
  part,
  result
}) => {
  const details = normalizeDetails(part);
  const criteria = normalizeCriteria(part);
  const scores = getPartDisplayScores(part, feedback, result);
  const highlightedDetails =
    activeDetailIndex === null || !details[activeDetailIndex]
      ? []
      : [details[activeDetailIndex]];
  const partNumber = part.partNumber || index + 1;
  const questionAnswers = buildQuestionAnswers(part);

  return (
    <section
      className="writing-feedback__task-section"
      id={`speaking-feedback-part-${partNumber}`}
    >
      <h2 className="writing-feedback__task-heading">Speaking Task {partNumber}</h2>

      <section className="writing-feedback__score-note">
        <p>{ROUNDING_NOTE}</p>
        <p>{APPRECIATION_TEXT}</p>
      </section>

      <section className="writing-feedback__scores" aria-label={`Speaking Part ${partNumber} band scores`}>
        {SCORE_ITEMS.map((item) => (
          <ScoreCard key={item.key} item={item} score={scores[item.key]} />
        ))}
      </section>

      <section className="writing-feedback__body">
        <article className="writing-feedback__essay-panel">
          <div className="writing-feedback__essay speaking-feedback__transcript">
            {questionAnswers.length > 0 ? (
              <div className="speaking-feedback__qa-list">
                {questionAnswers.map((item, itemIndex) => (
                  <div className="speaking-feedback__qa-item" key={`${part.key}-qa-${item.number}-${itemIndex}`}>
                    {item.question && (
                      <p className="speaking-feedback__qa-question">
                        <strong>{item.number}. {item.question}</strong>
                      </p>
                    )}
                    {item.answer && (
                      <p className="speaking-feedback__qa-answer">
                        {renderHighlightedText(item.answer, highlightedDetails)}
                      </p>
                    )}
                  </div>
                ))}
              </div>
            ) : (
              <>
                {part.promptHtml && (
                  <div
                    className="writing-feedback__prompt-card"
                    dangerouslySetInnerHTML={{ __html: part.promptHtml }}
                  />
                )}

                {splitParagraphs(part.transcript).map((paragraph, paragraphIndex) => (
                  <p key={`${part.key}-${paragraphIndex}`}>
                    {renderHighlightedText(paragraph, highlightedDetails)}
                  </p>
                ))}
              </>
            )}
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
                {part.teacherNote && (
                  <div className="writing-feedback__task-note">
                    {part.teacherNote}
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
                    onClick={() => onSelectDetail(part.key, detailIndex)}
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

const SpeakingFeedbackResult = ({ result }) => {
  const navigate = useNavigate();
  const feedback = useMemo(() => parseSpeakingFeedback(result?.speaking_feedback) || {}, [result]);
  const parts = useMemo(() => normalizeSpeakingParts(result, feedback), [result, feedback]);
  const displayParts = parts.length > 0 ? parts : [EMPTY_PART];
  const [activePartIndex, setActivePartIndex] = useState(0);
  const [activeDetailByPart, setActiveDetailByPart] = useState({});
  const [openSections, setOpenSections] = useState({ overall: true, detail: true });

  const toggleSection = (section) => {
    setOpenSections((current) => ({
      ...current,
      [section]: !current[section]
    }));
  };

  const handleSelectDetail = (partKey, detailIndex) => {
    setActiveDetailByPart((current) => ({
      ...current,
      [partKey]: detailIndex
    }));
  };

  const handleFooterPartClick = (part, index) => {
    const partNumber = part.partNumber || index + 1;

    setActivePartIndex(index);
    document
      .getElementById(`speaking-feedback-part-${partNumber}`)
      ?.scrollIntoView({ behavior: 'smooth', block: 'start' });
  };

  return (
    <div className="writing-feedback speaking-feedback">
      <header className="test-layout__header" style={{ '--font-size': 'normal' }}>
        <button className="test-layout__close" type="button" onClick={() => navigate(-1)}>
          <img src={closeIcon} alt="" />
        </button>
        <div className="test-layout__header-info">
          <img src={logo} alt="OWL IELTS" className="test-layout__logo" />
          <div className="test-layout__header-text">
            <div className="test-layout__header-label">Làm bài speaking</div>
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
        <SpeakingSummaryCard feedback={feedback} parts={displayParts} result={result} />

        {displayParts.map((part, index) => (
          <SpeakingPartFeedbackSection
            activeDetailIndex={activeDetailByPart[part.key] ?? 0}
            feedback={feedback}
            index={index}
            key={part.key}
            onSelectDetail={handleSelectDetail}
            onToggleSection={toggleSection}
            openSections={openSections}
            part={part}
            result={result}
          />
        ))}
      </main>

      {displayParts.length > 1 && (
        <footer className="test-layout__footer writing-feedback__pager">
          <div>
            <div className="test-layout__question-numbers writing-feedback__footer-tasks" aria-label="Speaking parts">
              {displayParts.map((part, index) => (
                <button
                  type="button"
                  key={`${part.key}-part-footer`}
                  className={`test-layout__question-number-item ${
                    index === activePartIndex ? 'answered' : ''
                  }`}
                  title={part.label}
                  aria-label={part.label}
                  onClick={() => handleFooterPartClick(part, index)}
                >
                  {part.partNumber || index + 1}
                </button>
              ))}
            </div>
          </div>
        </footer>
      )}
    </div>
  );
};

export default SpeakingFeedbackResult;
