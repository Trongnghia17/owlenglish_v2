export const SPEAKING_CRITERIA_ITEMS = [
  { key: 'vocabulary', title: 'Vocabulary', label: 'VC', color: '#2563eb' },
  { key: 'grammar', title: 'Grammar', label: 'GM', color: '#9333ea' },
  { key: 'pronunciation', title: 'Pronunciation', label: 'PR', color: '#f06423' },
  { key: 'fluency', title: 'Fluency', label: 'FL', color: '#65c932' }
];

export const parseSpeakingFeedback = (feedback) => {
  if (!feedback) return null;
  if (typeof feedback === 'string') {
    try {
      return JSON.parse(feedback);
    } catch {
      return null;
    }
  }

  return feedback;
};

export const hasSpeakingFeedback = (result) => {
  const feedback = parseSpeakingFeedback(result?.speaking_feedback);
  const parts = Array.isArray(feedback?.parts) ? feedback.parts : [];

  return Boolean(
    feedback &&
      (feedback.scores ||
        feedback.teacher_note ||
        feedback.summary_note ||
        parts.some(
          (part) =>
            part?.scores ||
            part?.teacher_note ||
            part?.transcript ||
            part?.answer ||
            (Array.isArray(part?.criteria) && part.criteria.length > 0) ||
            (Array.isArray(part?.details) && part.details.length > 0)
        ) ||
        (Array.isArray(feedback.criteria) && feedback.criteria.length > 0) ||
        (Array.isArray(feedback.details) && feedback.details.length > 0))
  );
};

export const createSpeakingSubmissionAnswers = ({
  groups = [],
  recordings = {},
  uploadedFiles = {},
  partNotes = {}
}) =>
  groups.flatMap((group) =>
    (group.questions || []).map((question) => {
      const uploadedFile = uploadedFiles[question.id];
      const answer = uploadedFile
        ? `uploaded:${uploadedFile.name}`
        : recordings[question.id]
          ? 'recorded'
          : '';
      const note = String(partNotes[group.part] || '').trim();

      return {
        question_id: question.sourceQuestionId || question.id,
        local_question_id: question.id,
        answer,
        answer_sections: note
          ? [
              {
                key: `part_${group.part}_note`,
                label: `Part ${group.part} note`,
                order: 1,
                answer: note
              }
            ]
          : []
      };
    })
  );
