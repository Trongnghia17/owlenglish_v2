import { memo } from 'react';
import SpeakingAudioPlayer from './SpeakingAudioPlayer';
import SpeakingCueCard, { getCueQuestionId } from './SpeakingCueCard';
import SpeakingRecordingControls from './SpeakingRecordingControls';

const PART_TWO_GUIDANCE = [
  'You will have to talk about the topic for one to two minutes.',
  'You have one minute to think about what you are going to say.',
  'You can make some notes to help you if you wish.'
];

const SpeakingPartTwo = memo(function SpeakingPartTwo({
  groups,
  note,
  onNoteChange,
  isRecording,
  recordings,
  recordingDurations,
  onStartRecording,
  onStopRecording,
  onUpload
}) {
  const questionId = getCueQuestionId(groups);
  const questionIsRecording = Boolean(questionId && isRecording[questionId]);
  const questionRecording = questionId ? recordings[questionId] : null;

  return (
    <div
      id={groups[0]?.id ? `question-group-${groups[0].id}` : undefined}
      className="speaking-test__part-two"
    >
      <div className="speaking-test__part-two-guidance">
        {PART_TWO_GUIDANCE.map((line) => (
          <p key={line}>{line}</p>
        ))}
      </div>

      <SpeakingCueCard groups={groups} />

      <section className="speaking-test__part-two-panel">
        <header className="speaking-test__part-two-panel-header">
          <h3>Ghi chú của bạn</h3>
        </header>
        <div className="speaking-test__part-two-note-body">
          <textarea
            className="speaking-test__part-two-note"
            value={note}
            onChange={(event) => onNoteChange(event.target.value)}
            placeholder="Nhập ghi chú tại đây..."
            aria-label="Ghi chú của bạn"
          />
        </div>
      </section>

      <section className="speaking-test__part-two-panel speaking-test__part-two-record-panel">
        <header className="speaking-test__part-two-panel-header">
          <h3>Thu âm</h3>
        </header>
        <div className="speaking-test__part-two-record-body">
          <SpeakingRecordingControls
            questionId={questionId}
            isRecording={questionIsRecording}
            hasRecording={Boolean(questionRecording)}
            recordingDuration={questionId ? recordingDurations[questionId] || 0 : 0}
            onStartRecording={onStartRecording}
            onStopRecording={onStopRecording}
            onUpload={onUpload}
          />

          {questionRecording && !questionIsRecording && (
            <div className="speaking-test__part-two-audio">
              <SpeakingAudioPlayer src={questionRecording} />
            </div>
          )}
        </div>
      </section>
    </div>
  );
});

export default SpeakingPartTwo;
