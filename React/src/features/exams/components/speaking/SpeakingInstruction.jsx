import { memo } from 'react';

const SpeakingInstruction = memo(function SpeakingInstruction({ content }) {
  if (!String(content || '').trim()) return null;

  return (
    <div
      className="speaking-test__instruction"
      dangerouslySetInnerHTML={{ __html: content }}
    />
  );
});

export default SpeakingInstruction;

