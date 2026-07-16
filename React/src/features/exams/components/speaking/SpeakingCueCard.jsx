import { memo } from 'react';

const hasHtmlTags = (content = '') => /<[a-z][\s\S]*>/i.test(content);

const escapeHtml = (content = '') =>
  String(content)
    .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#039;');

const formatPlainCueCard = (content = '') =>
  String(content)
    .split(/\n{2,}|\r?\n/)
    .map((line) => line.trim())
    .filter(Boolean)
    .map((line) => `<p>${escapeHtml(line)}</p>`)
    .join('');

const getCueQuestion = (groups) =>
  groups.flatMap((group) => group.questions || [])[0] || null;

export const getCueQuestionId = (groups) => getCueQuestion(groups)?.id;

const getCueCardHtml = (groups) => {
  const groupCueContent = String(groups[0]?.cueContent || '').trim();

  if (groupCueContent) {
    return hasHtmlTags(groupCueContent)
      ? groupCueContent
      : formatPlainCueCard(groupCueContent);
  }

  const cueQuestion = getCueQuestion(groups);
  const cueContent = String(cueQuestion?.content || '').trim();

  if (cueContent) {
    return hasHtmlTags(cueContent) ? cueContent : formatPlainCueCard(cueContent);
  }

  const fallbackTitle = groups[0]?.topicTitle || groups[0]?.title || 'Speaking Part 2';
  return `<p>${escapeHtml(fallbackTitle)}</p>`;
};

const SpeakingCueCard = memo(function SpeakingCueCard({ groups }) {
  const cueCardHtml = getCueCardHtml(groups);

  return (
    <section className="speaking-test__part-two-cue-card">
      <div
        className="speaking-test__part-two-cue-content"
        dangerouslySetInnerHTML={{ __html: cueCardHtml }}
      />
    </section>
  );
});

export default SpeakingCueCard;

