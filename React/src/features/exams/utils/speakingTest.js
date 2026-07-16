export const DEFAULT_SPEAKING_TIME_LIMIT_SECONDS = 900;
export const SUPPORTED_SPEAKING_AUDIO_TYPES = '.mp3,.wav,.m4a,.ogg,audio/*';

const getSectionGroups = (section) =>
  section?.question_groups || section?.questionGroups || [];

const parseMetadata = (metadata) => {
  if (!metadata) return {};
  if (typeof metadata === 'object') return metadata;

  try {
    return JSON.parse(metadata);
  } catch {
    return {};
  }
};

export const getSpeakingTimeLimitSeconds = (data) => {
  const minutes = Number(data?.time_limit);
  return Number.isFinite(minutes) && minutes > 0
    ? minutes * 60
    : DEFAULT_SPEAKING_TIME_LIMIT_SECONDS;
};

const toPartNumber = (value) => {
  if (value === null || value === undefined || value === '') return null;

  const match = String(value).match(/\d+/);
  const partNumber = Number(match?.[0] ?? value);

  return Number.isFinite(partNumber) && partNumber > 0 ? partNumber : null;
};

export const inferSpeakingPartNumber = (section, fallbackPart) => {
  const metadata = parseMetadata(section?.metadata);
  const explicitPart = [
    section?.part,
    section?.part_number,
    section?.partNumber,
    metadata.part,
    metadata.part_number,
    metadata.partNumber
  ].map(toPartNumber).find(Boolean);

  if (explicitPart) return explicitPart;

  const filterText = Array.isArray(section?.filters)
    ? section.filters.map((filter) => filter?.name || '').join(' ')
    : '';
  const match = `${section?.title || ''} ${filterText}`.match(/\bpart\s*(\d+)\b/i);

  return match ? Number(match[1]) : fallbackPart;
};

const removePartPrefix = (value = '') =>
  String(value || '')
    .replace(/^\s*(speaking\s*)?part\s*\d+\s*[:.-]?\s*/i, '')
    .trim();

const stripHtml = (value = '') =>
  String(value || '')
    .replace(/<[^>]*>/g, ' ')
    .replace(/&nbsp;/gi, ' ')
    .replace(/\s+/g, ' ')
    .trim();

const toTopicTitle = (value = '') => {
  const text = stripHtml(value);
  return text.length > 80 ? `${text.slice(0, 77)}...` : text;
};

const getFilterTopic = (section) => {
  if (!Array.isArray(section?.filters)) return '';

  const topicFilter = section.filters.find((filter) => {
    const name = String(filter?.name || '').trim();
    return name && !/^speaking$/i.test(name) && !/^part\s*\d+$/i.test(name);
  });

  return topicFilter?.name || '';
};

const getTopicTitle = (section, group, index) => {
  const sectionMetadata = parseMetadata(section?.metadata);
  const groupMetadata = parseMetadata(group?.metadata);

  return (
    group?.title ||
    group?.name ||
    groupMetadata.topic ||
    groupMetadata.title ||
    toTopicTitle(group?.content) ||
    toTopicTitle(group?.instructions) ||
    sectionMetadata.topic ||
    sectionMetadata.title ||
    getFilterTopic(section) ||
    removePartPrefix(section?.title) ||
    `Topic ${index + 1}`
  );
};

const normalizeQuestions = (questions, startNumber) => {
  let nextNumber = startNumber;

  const normalizedQuestions = questions.map((question) => {
    const configuredSpan = Number(question?.question_span);
    const questionSpan = [1, 2, 3].includes(configuredSpan) ? configuredSpan : 1;
    const number = nextNumber;
    nextNumber += questionSpan;

    return {
      ...question,
      sourceQuestionId: question.sourceQuestionId ?? question.id,
      number,
      questionSpan,
      numberLabel: questionSpan > 1 ? `${number} - ${number + questionSpan - 1}` : String(number),
      displayNumber: number
    };
  });

  return { questions: normalizedQuestions, nextNumber };
};

export const normalizeSpeakingSection = (section, partNumber, startNumber) => {
  const directQuestions = Array.isArray(section?.questions) ? section.questions : [];
  const sectionGroups = getSectionGroups(section).filter(
    (group) => Array.isArray(group?.questions) && group.questions.length > 0
  );
  const groups = [];
  let nextQuestionNumber = startNumber;

  if (sectionGroups.length > 0) {
    sectionGroups.forEach((group, groupIndex) => {
      const normalized = normalizeQuestions(group.questions, nextQuestionNumber);
      const questions = normalized.questions;

      groups.push({
        id: group.id ? `group-${group.id}` : `section-${section.id}-group-${groupIndex}`,
        part: partNumber,
        section_id: section.id,
        topicTitle: getTopicTitle(section, group, groupIndex),
        title: section?.title || `Part ${partNumber}`,
        content: section?.content || group?.instructions || group?.content || '',
        cueContent: group?.content || '',
        questions
      });

      nextQuestionNumber = normalized.nextNumber;
    });

    return { groups, nextQuestionNumber };
  }

  if (directQuestions.length > 0) {
    const normalized = normalizeQuestions(directQuestions, nextQuestionNumber);
    const questions = normalized.questions;

    groups.push({
      id: `section-${section.id}`,
      part: partNumber,
      section_id: section.id,
      topicTitle: getTopicTitle(section, null, 0),
      title: section?.title || `Part ${partNumber}`,
      content: section?.content || '',
      questions
    });

    nextQuestionNumber = normalized.nextNumber;
  }

  return { groups, nextQuestionNumber };
};

export const createSpeakingPartsFromGroups = (groups) => {
  const partsByNumber = new Map();

  groups.forEach((group) => {
    if (!partsByNumber.has(group.part)) {
      partsByNumber.set(group.part, {
        part: group.part,
        name: `Part ${group.part}`,
        headerLabel: `Làm bài Part ${group.part}`,
        footerLabel: `Part ${group.part}`
      });
    }
  });

  return Array.from(partsByNumber.values()).sort((a, b) => a.part - b.part);
};

export const formatSpeakingDuration = (seconds = 0) => {
  const safeSeconds = Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
  const mins = Math.floor(safeSeconds / 60);
  const secs = safeSeconds % 60;
  return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
};

export const formatSpeakingFileSize = (bytes = 0) => {
  if (!Number.isFinite(bytes) || bytes <= 0) return '0 KB';
  if (bytes >= 1024 * 1024) return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
  return `${Math.ceil(bytes / 1024)} KB`;
};
