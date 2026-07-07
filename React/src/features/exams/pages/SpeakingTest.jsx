import { useCallback, useEffect, useMemo, useRef, useState, memo } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import TestLayout from '../components/TestLayout';
import { getSkillById } from '../api/exams.api';
import './SpeakingTest.css';

const DEFAULT_TIME_LIMIT_SECONDS = 900;
const SUPPORTED_AUDIO_TYPES = '.mp3,.wav,.m4a,.ogg,audio/*';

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

const getTimeLimitSeconds = (data) => {
  const minutes = Number(data?.time_limit);
  return Number.isFinite(minutes) && minutes > 0
    ? minutes * 60
    : DEFAULT_TIME_LIMIT_SECONDS;
};

const toPartNumber = (value) => {
  if (value === null || value === undefined || value === '') return null;

  const match = String(value).match(/\d+/);
  const partNumber = Number(match?.[0] ?? value);

  return Number.isFinite(partNumber) && partNumber > 0 ? partNumber : null;
};

const inferPartNumber = (section, fallbackPart) => {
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
    sectionMetadata.topic ||
    sectionMetadata.title ||
    getFilterTopic(section) ||
    removePartPrefix(section?.title) ||
    `Topic ${index + 1}`
  );
};

const normalizeQuestions = (questions, startNumber) =>
  questions.map((question, index) => ({
    ...question,
    sourceQuestionId: question.sourceQuestionId ?? question.id,
    number: startNumber + index,
    displayNumber: index + 1
  }));

const normalizeSpeakingSection = (section, partNumber, startNumber) => {
  const directQuestions = Array.isArray(section?.questions) ? section.questions : [];
  const sectionGroups = getSectionGroups(section).filter(
    (group) => Array.isArray(group?.questions) && group.questions.length > 0
  );
  const groups = [];
  let nextQuestionNumber = startNumber;

  if (sectionGroups.length > 0) {
    sectionGroups.forEach((group, groupIndex) => {
      const questions = normalizeQuestions(group.questions, nextQuestionNumber);

      groups.push({
        id: group.id ? `group-${group.id}` : `section-${section.id}-group-${groupIndex}`,
        part: partNumber,
        section_id: section.id,
        topicTitle: getTopicTitle(section, group, groupIndex),
        title: section?.title || `Part ${partNumber}`,
        content: section?.content || group?.instructions || group?.content || '',
        questions
      });

      nextQuestionNumber += questions.length;
    });

    return { groups, nextQuestionNumber };
  }

  if (directQuestions.length > 0) {
    const questions = normalizeQuestions(directQuestions, nextQuestionNumber);

    groups.push({
      id: `section-${section.id}`,
      part: partNumber,
      section_id: section.id,
      topicTitle: getTopicTitle(section, null, 0),
      title: section?.title || `Part ${partNumber}`,
      content: section?.content || '',
      questions
    });

    nextQuestionNumber += questions.length;
  }

  return { groups, nextQuestionNumber };
};

const createPartsFromGroups = (groups) => {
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

const formatDuration = (seconds = 0) => {
  const safeSeconds = Number.isFinite(seconds) ? Math.max(0, Math.floor(seconds)) : 0;
  const mins = Math.floor(safeSeconds / 60);
  const secs = safeSeconds % 60;
  return `${mins.toString().padStart(2, '0')}:${secs.toString().padStart(2, '0')}`;
};

const formatFileSize = (bytes = 0) => {
  if (!Number.isFinite(bytes) || bytes <= 0) return '0 KB';
  if (bytes >= 1024 * 1024) return `${(bytes / 1024 / 1024).toFixed(1)} MB`;
  return `${Math.ceil(bytes / 1024)} KB`;
};

const InstructionContent = memo(function InstructionContent({ content }) {
  return (
    <div
      className="speaking-test__instruction"
      dangerouslySetInnerHTML={{ __html: content }}
    />
  );
});

const MicIcon = () => (
  <svg width="14" height="14" viewBox="0 0 20 20" fill="none" aria-hidden="true">
    <path d="M10 12.5a3.33 3.33 0 0 0 3.33-3.33v-5a3.33 3.33 0 0 0-6.66 0v5A3.33 3.33 0 0 0 10 12.5Zm5.83-4.17a.83.83 0 0 0-.83.84 5 5 0 0 1-10 0 .83.83 0 1 0-1.67 0 6.67 6.67 0 0 0 5.84 6.6v1.73H7.5a.83.83 0 1 0 0 1.67h5a.83.83 0 1 0 0-1.67h-1.67v-1.73a6.67 6.67 0 0 0 5.84-6.6.83.83 0 0 0-.84-.84Z" fill="currentColor" />
  </svg>
);

const UploadIcon = ({ size = 14 }) => (
  <svg width={size} height={size} viewBox="0 0 17 14" fill="none" aria-hidden="true">
    <path d="M13.69 3.5A5.84 5.84 0 0 0 2.56 5.08a3.34 3.34 0 0 0 .78 6.58.83.83 0 1 0 0-1.67 1.67 1.67 0 0 1 0-3.33.83.83 0 0 0 .83-.83 4.17 4.17 0 0 1 8.11-1.34.83.83 0 0 0 .65.55 2.5 2.5 0 0 1 .62 4.87.83.83 0 0 0 .42 1.61 4.17 4.17 0 0 0-.28-8.02ZM8.93 5.23a.83.83 0 0 0-1.18 0l-2.5 2.5a.84.84 0 0 0 1.18 1.18l1.08-1.08v4.66a.83.83 0 1 0 1.66 0V7.83l1.08 1.08a.84.84 0 0 0 1.18-1.18l-2.5-2.5Z" fill="currentColor" />
  </svg>
);

const RecordedIcon = () => (
  <svg width="13" height="13" viewBox="0 0 16 16" fill="none" aria-hidden="true">
    <path d="M8 1.5a6.5 6.5 0 1 0 0 13 6.5 6.5 0 0 0 0-13Zm3.02 5.2-3.6 3.6a.62.62 0 0 1-.88 0L4.98 8.74a.63.63 0 0 1 .88-.88l1.12 1.12 3.16-3.16a.63.63 0 1 1 .88.88Z" fill="currentColor" />
  </svg>
);

const AudioFileIcon = () => (
  <svg width="32" height="32" viewBox="0 0 32 32" fill="none" aria-hidden="true">
    <path d="M19 3H9a3 3 0 0 0-3 3v20a3 3 0 0 0 3 3h14a3 3 0 0 0 3-3V10l-7-7Z" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
    <path d="M19 3v7h7" stroke="currentColor" strokeWidth="2" strokeLinejoin="round" />
    <path d="M12 22v-4.5a3.5 3.5 0 0 1 7 0V22" stroke="currentColor" strokeWidth="2" strokeLinecap="round" />
    <path d="M10.5 22H13v4h-2.5A1.5 1.5 0 0 1 9 24.5v-1A1.5 1.5 0 0 1 10.5 22Zm8.5 0h2.5a1.5 1.5 0 0 1 1.5 1.5v1a1.5 1.5 0 0 1-1.5 1.5H19v-4Z" fill="currentColor" />
  </svg>
);

const RecordedAudio = memo(function RecordedAudio({ src }) {
  const audioRef = useRef(null);
  const [isPlaying, setIsPlaying] = useState(false);
  const [duration, setDuration] = useState(0);
  const [currentTime, setCurrentTime] = useState(0);

  useEffect(() => {
    setIsPlaying(false);
    setCurrentTime(0);
    setDuration(0);
  }, [src]);

  const progress = duration > 0 ? (currentTime / duration) * 100 : 0;

  const togglePlayback = () => {
    const audio = audioRef.current;
    if (!audio) return;

    if (audio.paused) {
      audio.play();
      return;
    }

    audio.pause();
  };

  const handleSeek = (event) => {
    const audio = audioRef.current;
    if (!audio || duration <= 0) return;

    const nextTime = (Number(event.target.value) / 100) * duration;
    audio.currentTime = nextTime;
    setCurrentTime(nextTime);
  };

  return (
    <div className="speaking-test__audio-player">
      <audio
        ref={audioRef}
        src={src}
        preload="metadata"
        onLoadedMetadata={(event) => setDuration(event.currentTarget.duration || 0)}
        onTimeUpdate={(event) => setCurrentTime(event.currentTarget.currentTime || 0)}
        onPlay={() => setIsPlaying(true)}
        onPause={() => setIsPlaying(false)}
        onEnded={() => setIsPlaying(false)}
      />
      <button
        type="button"
        className="speaking-test__audio-play"
        onClick={togglePlayback}
        aria-label={isPlaying ? 'Pause recording' : 'Play recording'}
      >
        {isPlaying ? (
          <svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true">
            <path d="M3 2h2v8H3V2Zm4 0h2v8H7V2Z" fill="currentColor" />
          </svg>
        ) : (
          <svg width="12" height="12" viewBox="0 0 12 12" fill="none" aria-hidden="true">
            <path d="M3.5 2.5v7l6-3.5-6-3.5Z" fill="currentColor" />
          </svg>
        )}
      </button>
      <span className="speaking-test__audio-time">{formatDuration(currentTime)}</span>
      <input
        type="range"
        min="0"
        max="100"
        value={progress}
        onChange={handleSeek}
        className="speaking-test__audio-range"
        style={{ '--progress': `${progress}%` }}
        aria-label="Recording progress"
      />
      <span className="speaking-test__audio-time">{formatDuration(duration)}</span>
      <svg className="speaking-test__audio-volume" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true">
        <path d="M2 6v4h3l4 3V3L5 6H2Z" fill="currentColor" />
        <path d="M11 5.5a3.5 3.5 0 0 1 0 5M13 4a5.75 5.75 0 0 1 0 8" stroke="currentColor" strokeWidth="1.3" strokeLinecap="round" />
      </svg>
    </div>
  );
});

const QuestionContent = memo(function QuestionContent({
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
          {question.displayNumber || qIndex + 1}
        </span>
        <div
          className="speaking-test__question-text"
          dangerouslySetInnerHTML={{ __html: question.content || '' }}
        />
      </div>

      <div className="speaking-test__recording-controls">
        <div className="speaking-test__action-buttons">
          <button
            type="button"
            className={`speaking-test__action-btn speaking-test__record-btn ${questionIsRecording ? 'recording' : ''}`}
            onClick={() =>
              questionIsRecording
                ? onStopRecording(question.id)
                : onStartRecording(question.id)
            }
          >
            {questionIsRecording ? (
              <span className="speaking-test__stop-dot" aria-hidden="true" />
            ) : (
              <MicIcon />
            )}
            {questionIsRecording ? 'Dừng lại' : 'Thu âm'}
          </button>

          <button
            type="button"
            className="speaking-test__action-btn speaking-test__upload-btn"
            onClick={() => onUpload(question.id)}
          >
            <UploadIcon />
            Tải lên file ghi âm
          </button>

          {questionIsRecording && (
            <span className="speaking-test__recording-timer">
              <span aria-hidden="true" />
              {formatDuration(recordingDurations[question.id] || 0)}
            </span>
          )}

          {questionRecording && !questionIsRecording && (
            <span className="speaking-test__recorded-status">
              <RecordedIcon />
              Đã ghi
            </span>
          )}
        </div>

        {questionRecording && !questionIsRecording && (
          <RecordedAudio src={questionRecording} />
        )}
      </div>
    </div>
  );
}, (prevProps, nextProps) => {
  const questionId = nextProps.question.id;

  return (
    prevProps.question.id === nextProps.question.id &&
    prevProps.question.content === nextProps.question.content &&
    prevProps.question.displayNumber === nextProps.question.displayNumber &&
    prevProps.qIndex === nextProps.qIndex &&
    prevProps.isRecording[questionId] === nextProps.isRecording[questionId] &&
    prevProps.recordings[questionId] === nextProps.recordings[questionId] &&
    prevProps.recordingDurations[questionId] === nextProps.recordingDurations[questionId]
  );
});

const UploadModal = memo(function UploadModal({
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
          accept={SUPPORTED_AUDIO_TYPES}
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
              <span>{formatFileSize(file.size)}</span>
            </div>
            <button
              type="button"
              className="speaking-test__selected-file-remove"
              onClick={onClearFile}
              aria-label="Remove selected file"
            >
              ×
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

const SpeakingTest = () => {
  const { skillId, sectionId } = useParams();
  const navigate = useNavigate();

  const [answers, setAnswers] = useState({});
  const [timeRemaining, setTimeRemaining] = useState(DEFAULT_TIME_LIMIT_SECONDS);
  const [currentPartTab, setCurrentPartTab] = useState(1);
  const [loading, setLoading] = useState(true);
  const [skillData, setSkillData] = useState(null);
  const [sectionData, setSectionData] = useState(null);
  const [questionGroups, setQuestionGroups] = useState([]);
  const [parts, setParts] = useState([]);
  const [fontSize, setFontSize] = useState('normal');
  const [recordings, setRecordings] = useState({});
  const [uploadedFiles, setUploadedFiles] = useState({});
  const [isRecording, setIsRecording] = useState({});
  const [recordingDurations, setRecordingDurations] = useState({});
  const [uploadModal, setUploadModal] = useState({
    open: false,
    questionId: null,
    file: null
  });

  const mediaRecorderRef = useRef({});
  const audioChunksRef = useRef({});
  const recordingTimersRef = useRef({});
  const fileInputRef = useRef(null);
  const objectUrlsRef = useRef(new Set());

  const clearRecordingTimer = useCallback((questionId) => {
    if (recordingTimersRef.current[questionId]) {
      clearInterval(recordingTimersRef.current[questionId]);
      delete recordingTimersRef.current[questionId];
    }
  }, []);

  const saveRecording = useCallback((questionId, audioUrl) => {
    setRecordings((currentRecordings) => {
      if (currentRecordings[questionId]) {
        URL.revokeObjectURL(currentRecordings[questionId]);
        objectUrlsRef.current.delete(currentRecordings[questionId]);
      }

      objectUrlsRef.current.add(audioUrl);

      return {
        ...currentRecordings,
        [questionId]: audioUrl
      };
    });
    setAnswers((currentAnswers) => ({
      ...currentAnswers,
      [questionId]: 'recorded'
    }));
  }, []);

  useEffect(() => {
    const recordingTimers = recordingTimersRef.current;
    const objectUrls = objectUrlsRef.current;

    return () => {
      Object.values(recordingTimers).forEach((timerId) => {
        clearInterval(timerId);
      });
      objectUrls.forEach((recordingUrl) => {
        URL.revokeObjectURL(recordingUrl);
      });
      objectUrls.clear();
    };
  }, []);

  useEffect(() => {
    const applyTestData = (data) => {
      if (data?.time_limit) {
        setTimeRemaining(getTimeLimitSeconds(data));
      }
    };

    const applyNormalizedGroups = (groups, preferredPart = null) => {
      const nextParts = createPartsFromGroups(groups);
      const activePart = nextParts.some((part) => part.part === preferredPart)
        ? preferredPart
        : nextParts[0]?.part || 1;

      setQuestionGroups(groups);
      setParts(nextParts);
      setCurrentPartTab(activePart);
    };

    const fetchExamData = async () => {
      try {
        setLoading(true);
        setAnswers({});
        setRecordings({});
        setUploadedFiles({});
        setIsRecording({});
        setRecordingDurations({});
        setUploadModal({ open: false, questionId: null, file: null });
        setQuestionGroups([]);
        setParts([]);
        setSkillData(null);
        setSectionData(null);
        setTimeRemaining(DEFAULT_TIME_LIMIT_SECONDS);

        const response = await getSkillById(skillId, { with_sections: true });
        const skill = response.data?.data || response.data;
        const sections = skill?.sections || [];
        const selectedSectionIndex = sectionId
          ? sections.findIndex((section) => String(section.id) === String(sectionId))
          : -1;
        const selectedSection = selectedSectionIndex >= 0 ? sections[selectedSectionIndex] : null;
        const selectedPart = selectedSection
          ? inferPartNumber(selectedSection, selectedSectionIndex + 1)
          : null;
        const allGroups = [];
        let nextQuestionNumber = 1;

        sections.forEach((section, sectionIndex) => {
          const partNumber = inferPartNumber(section, sectionIndex + 1);
          const normalized = normalizeSpeakingSection(section, partNumber, nextQuestionNumber);

          allGroups.push(...normalized.groups);
          nextQuestionNumber = normalized.nextQuestionNumber;
        });

        setSkillData(skill);
        setSectionData(selectedSection);
        applyNormalizedGroups(allGroups, selectedPart);
        applyTestData(skill);
      } catch (error) {
        console.error('Error fetching speaking exam:', error);
      } finally {
        setLoading(false);
      }
    };

    fetchExamData();
  }, [skillId, sectionId]);

  const currentPartGroups = useMemo(
    () => questionGroups.filter((group) => group.part === currentPartTab),
    [questionGroups, currentPartTab]
  );

  const currentPartInstruction = currentPartGroups.find(
    (group) => String(group.content || '').trim() !== ''
  )?.content;

  const startRecording = async (questionId) => {
    try {
      if (isRecording[questionId]) return;

      const stream = await navigator.mediaDevices.getUserMedia({ audio: true });
      const mediaRecorder = new MediaRecorder(stream);

      mediaRecorderRef.current[questionId] = mediaRecorder;
      audioChunksRef.current[questionId] = [];

      mediaRecorder.ondataavailable = (event) => {
        if (event.data.size > 0) {
          audioChunksRef.current[questionId].push(event.data);
        }
      };

      mediaRecorder.onstop = () => {
        const audioBlob = new Blob(audioChunksRef.current[questionId], { type: 'audio/webm' });
        const audioUrl = URL.createObjectURL(audioBlob);

        saveRecording(questionId, audioUrl);
        stream.getTracks().forEach((track) => track.stop());
        clearRecordingTimer(questionId);
      };

      mediaRecorder.start();
      setRecordingDurations((currentDurations) => ({
        ...currentDurations,
        [questionId]: 0
      }));
      recordingTimersRef.current[questionId] = setInterval(() => {
        setRecordingDurations((currentDurations) => ({
          ...currentDurations,
          [questionId]: (currentDurations[questionId] || 0) + 1
        }));
      }, 1000);
      setIsRecording((currentState) => ({ ...currentState, [questionId]: true }));
    } catch (error) {
      console.error('Error starting recording:', error);
      alert('Không thể truy cập microphone. Vui lòng kiểm tra quyền truy cập.');
    }
  };

  const stopRecording = (questionId) => {
    const recorder = mediaRecorderRef.current[questionId];

    if (recorder && recorder.state !== 'inactive') {
      recorder.stop();
    }

    clearRecordingTimer(questionId);
    setIsRecording((currentState) => ({ ...currentState, [questionId]: false }));
  };

  const handleSubmit = () => {
    console.log('Submitting speaking answers:', { recordings, uploadedFiles });
  };

  const handleUpload = (questionId) => {
    setUploadModal({
      open: true,
      questionId,
      file: uploadedFiles[questionId] || null
    });
  };

  const closeUploadModal = () => {
    setUploadModal({ open: false, questionId: null, file: null });
    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  };

  const chooseUploadFile = (file) => {
    if (!file) return;

    setUploadModal((currentModal) => ({
      ...currentModal,
      file
    }));

    if (fileInputRef.current) {
      fileInputRef.current.value = '';
    }
  };

  const confirmUpload = () => {
    if (!uploadModal.questionId || !uploadModal.file) return;

    const audioUrl = URL.createObjectURL(uploadModal.file);

    saveRecording(uploadModal.questionId, audioUrl);
    setUploadedFiles((currentFiles) => ({
      ...currentFiles,
      [uploadModal.questionId]: uploadModal.file
    }));
    closeUploadModal();
  };

  if (loading) {
    return <div className="speaking-test__loading">Loading...</div>;
  }

  if ((!skillData && !sectionData) || questionGroups.length === 0) {
    return (
      <div className="speaking-test__loading">
        <p>Không tìm thấy dữ liệu bài thi</p>
        <button type="button" onClick={() => navigate(-1)}>Quay lại</button>
      </div>
    );
  }

  return (
    <TestLayout
      examData={skillData || sectionData}
      skillData={skillData}
      sectionData={sectionData}
      timeRemaining={timeRemaining}
      setTimeRemaining={setTimeRemaining}
      parts={parts}
      currentPartTab={currentPartTab}
      setCurrentPartTab={setCurrentPartTab}
      questionGroups={questionGroups}
      answers={answers}
      onSubmit={handleSubmit}
      showQuestionNumbers={true}
      fontSize={fontSize}
      onFontSizeChange={setFontSize}
    >
      <div className="speaking-test__main">
        <div className={`speaking-test__content ${fontSize !== 'normal' ? `speaking-test__content--${fontSize}` : ''}`}>
          <div className="speaking-test__part-header">
            <h2 className="speaking-test__part-title">
              Speaking Part {currentPartTab}
            </h2>
          </div>

          {currentPartInstruction && (
            <InstructionContent content={currentPartInstruction} />
          )}

          <div className="speaking-test__topics">
            {currentPartGroups.map((group) => (
              <section key={group.id} className="speaking-test__topic-card">
                <header className="speaking-test__topic-header">
                  <h3>{group.topicTitle}</h3>
                </header>
                <div className="speaking-test__question-list">
                  {group.questions?.map((question, qIndex) => (
                    <QuestionContent
                      key={question.id}
                      question={question}
                      qIndex={qIndex}
                      isRecording={isRecording}
                      recordings={recordings}
                      recordingDurations={recordingDurations}
                      onStartRecording={startRecording}
                      onStopRecording={stopRecording}
                      onUpload={handleUpload}
                    />
                  ))}
                </div>
              </section>
            ))}
          </div>
        </div>
      </div>

      {uploadModal.open && (
        <UploadModal
          file={uploadModal.file}
          onChooseFile={chooseUploadFile}
          onClearFile={() => setUploadModal((currentModal) => ({ ...currentModal, file: null }))}
          onClose={closeUploadModal}
          onConfirm={confirmUpload}
          onDropFile={chooseUploadFile}
          fileInputRef={fileInputRef}
        />
      )}
    </TestLayout>
  );
};

export default SpeakingTest;
