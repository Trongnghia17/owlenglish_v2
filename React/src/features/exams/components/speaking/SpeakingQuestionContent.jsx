import { memo } from 'react';
import SpeakingAudioPlayer from './SpeakingAudioPlayer';
import SpeakingRecordingControls from './SpeakingRecordingControls';

const SpeakingQuestionContent = memo(function SpeakingQuestionContent({
  question,
  qIndex,
  isRecording,
  recordings,
  recordingDurations,
  onStartRecording,
  onStopRecording,
  onUpload
}) {
  const questionIsRecording = isRecording[question.id] || false;
  const questionRecording = recordings[question.id];

  return (
    <div className={`speaking-test__question-row ${questionRecording ? 'has-recording' : ''}`}>
      <div className="speaking-test__question-line">
        <span className="speaking-test__question-number">
          {question.numberLabel || question.displayNumber || qIndex + 1}
        </span>
        <div
          className="speaking-test__question-text"
          dangerouslySetInnerHTML={{ __html: question.content || '' }}
        />
      </div>

      <div className="speaking-test__recording-controls">
        <SpeakingRecordingControls
          questionId={question.id}
          isRecording={questionIsRecording}
          hasRecording={Boolean(questionRecording)}
          recordingDuration={recordingDurations[question.id] || 0}
          onStartRecording={onStartRecording}
          onStopRecording={onStopRecording}
          onUpload={onUpload}
        />

        {questionRecording && !questionIsRecording && (
          <SpeakingAudioPlayer src={questionRecording} />
        )}
      </div>
    </div>
  );
});

export default SpeakingQuestionContent;
