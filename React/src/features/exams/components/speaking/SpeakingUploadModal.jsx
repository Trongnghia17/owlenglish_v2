import { memo } from 'react';
import {
  formatSpeakingFileSize,
  SUPPORTED_SPEAKING_AUDIO_TYPES
} from '../../utils/speakingTest';
import { AudioFileIcon, UploadIcon } from './SpeakingIcons';

const SpeakingUploadModal = memo(function SpeakingUploadModal({
  file,
  onChooseFile,
  onClearFile,
  onClose,
  onConfirm,
  onDropFile,
  fileInputRef
}) {
  return (
    <div className="speaking-test__upload-overlay" onClick={onClose}>
      <div className="speaking-test__upload-modal" onClick={(event) => event.stopPropagation()}>
        <button
          type="button"
          className="speaking-test__upload-close"
          onClick={onClose}
          aria-label="Close upload modal"
        >
          <svg width="14" height="14" viewBox="0 0 14 14" fill="none" aria-hidden="true">
            <path d="M11 3 3 11M3 3l8 8" stroke="currentColor" strokeWidth="1.7" strokeLinecap="round" />
          </svg>
        </button>

        <div className="speaking-test__upload-icon">
          <AudioFileIcon />
        </div>
        <h3 className="speaking-test__upload-title">Tải lên file ghi âm</h3>
        <p className="speaking-test__upload-subtitle">
          Định dạng hỗ trợ: MP3, WAV, M4A, OGG
        </p>

        <input
          ref={fileInputRef}
          type="file"
          accept={SUPPORTED_SPEAKING_AUDIO_TYPES}
          className="speaking-test__file-input"
          onChange={(event) => onChooseFile(event.target.files?.[0] || null)}
        />

        {file ? (
          <div className="speaking-test__selected-file">
            <div className="speaking-test__selected-file-icon">
              <AudioFileIcon />
            </div>
            <div className="speaking-test__selected-file-info">
              <strong>{file.name}</strong>
              <span>{formatSpeakingFileSize(file.size)}</span>
            </div>
            <button
              type="button"
              className="speaking-test__selected-file-remove"
              onClick={onClearFile}
              aria-label="Remove selected file"
            >
              x
            </button>
          </div>
        ) : (
          <button
            type="button"
            className="speaking-test__dropzone"
            onClick={() => fileInputRef.current?.click()}
            onDragOver={(event) => event.preventDefault()}
            onDrop={(event) => {
              event.preventDefault();
              onDropFile(event.dataTransfer.files?.[0] || null);
            }}
          >
            <UploadIcon size={24} />
            <strong>Kéo thả file vào đây</strong>
            <span>hoặc click để chọn file</span>
          </button>
        )}

        <button
          type="button"
          className="speaking-test__upload-submit"
          disabled={!file}
          onClick={onConfirm}
        >
          <UploadIcon size={16} />
          Tải lên bài làm
        </button>
        <button
          type="button"
          className="speaking-test__upload-cancel"
          onClick={onClose}
        >
          Hủy
        </button>
      </div>
    </div>
  );
});

export default SpeakingUploadModal;

