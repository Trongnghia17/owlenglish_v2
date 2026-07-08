import { memo } from 'react';
import SpeakingQuestionContent from './SpeakingQuestionContent';

const SpeakingDefaultPart = memo(function SpeakingDefaultPart({
  groups,
  isRecording,
  recordings,
  recordingDurations,
  onStartRecording,
  onStopRecording,
  onUpload
}) {
  return (
    <div className="speaking-test__topics">
      {groups.map((group) => (
        <section
          key={group.id}
          id={`question-group-${group.id}`}
          className="speaking-test__topic-card"
        >
          <header className="speaking-test__topic-header">
            <h3>{group.topicTitle}</h3>
          </header>
          <div className="speaking-test__question-list">
            {group.questions?.map((question, qIndex) => (
              <SpeakingQuestionContent
                key={question.id}
                question={question}
                qIndex={qIndex}
                isRecording={isRecording}
                recordings={recordings}
                recordingDurations={recordingDurations}
                onStartRecording={onStartRecording}
                onStopRecording={onStopRecording}
                onUpload={onUpload}
              />
            ))}
          </div>
        </section>
      ))}
    </div>
  );
});

export default SpeakingDefaultPart;

