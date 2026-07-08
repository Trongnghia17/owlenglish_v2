import { memo } from 'react';
import { formatSpeakingDuration } from '../../utils/speakingTest';
import { MicIcon, RecordedIcon, UploadIcon } from './SpeakingIcons';

const SpeakingRecordingControls = memo(function SpeakingRecordingControls({
  questionId,
  isRecording,
  hasRecording,
  recordingDuration,
  onStartRecording,
  onStopRecording,
  onUpload
}) {
  if (!questionId) return null;

  return (
    <div className="speaking-test__action-buttons">
      <button
        type="button"
        className={`speaking-test__action-btn speaking-test__record-btn ${isRecording ? 'recording' : ''}`}
        onClick={() =>
          isRecording
            ? onStopRecording(questionId)
            : onStartRecording(questionId)
        }
      >
        {isRecording ? (
          <span className="speaking-test__stop-dot" aria-hidden="true" />
        ) : (
          <MicIcon />
        )}
        {isRecording ? 'Dừng lại' : 'Thu âm'}
      </button>

      <button
        type="button"
        className="speaking-test__action-btn speaking-test__upload-btn"
        onClick={() => onUpload(questionId)}
      >
        <UploadIcon />
        Tải lên file ghi âm
      </button>

      {isRecording && (
        <span className="speaking-test__recording-timer">
          <span aria-hidden="true" />
          {formatSpeakingDuration(recordingDuration || 0)}
        </span>
      )}

      {hasRecording && !isRecording && (
        <span className="speaking-test__recorded-status">
          <RecordedIcon />
          Đã ghi
        </span>
      )}
    </div>
  );
});

export default SpeakingRecordingControls;
