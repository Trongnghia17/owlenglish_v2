import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useParams, useNavigate } from 'react-router-dom';
import TestLayout from '../components/TestLayout';
import SpeakingDefaultPart from '../components/speaking/SpeakingDefaultPart';
import SpeakingInstruction from '../components/speaking/SpeakingInstruction';
import SpeakingPartTwo from '../components/speaking/SpeakingPartTwo';
import SpeakingUploadModal from '../components/speaking/SpeakingUploadModal';
import { getSkillById } from '../api/exams.api';
import {
  createSpeakingPartsFromGroups,
  DEFAULT_SPEAKING_TIME_LIMIT_SECONDS,
  getSpeakingTimeLimitSeconds,
  inferSpeakingPartNumber,
  normalizeSpeakingSection
} from '../utils/speakingTest';
import './SpeakingTest.css';

const SpeakingTest = () => {
  const { skillId, sectionId } = useParams();
  const navigate = useNavigate();

  const [answers, setAnswers] = useState({});
  const [timeRemaining, setTimeRemaining] = useState(DEFAULT_SPEAKING_TIME_LIMIT_SECONDS);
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
  const [partNotes, setPartNotes] = useState({});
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
    const applyNormalizedGroups = (groups, preferredPart = null) => {
      const nextParts = createSpeakingPartsFromGroups(groups);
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
        setPartNotes({});
        setUploadModal({ open: false, questionId: null, file: null });
        setQuestionGroups([]);
        setParts([]);
        setSkillData(null);
        setSectionData(null);
        setTimeRemaining(DEFAULT_SPEAKING_TIME_LIMIT_SECONDS);

        const response = await getSkillById(skillId, { with_sections: true });
        const skill = response.data?.data || response.data;
        const sections = skill?.sections || [];
        const selectedSectionIndex = sectionId
          ? sections.findIndex((section) => String(section.id) === String(sectionId))
          : -1;
        const selectedSection = selectedSectionIndex >= 0 ? sections[selectedSectionIndex] : null;
        const selectedPart = selectedSection
          ? inferSpeakingPartNumber(selectedSection, selectedSectionIndex + 1)
          : null;
        const allGroups = [];
        let nextQuestionNumber = 1;

        sections.forEach((section, sectionIndex) => {
          const partNumber = inferSpeakingPartNumber(section, sectionIndex + 1);
          const normalized = normalizeSpeakingSection(section, partNumber, nextQuestionNumber);

          allGroups.push(...normalized.groups);
          nextQuestionNumber = normalized.nextQuestionNumber;
        });

        setSkillData(skill);
        setSectionData(selectedSection);
        setTimeRemaining(getSpeakingTimeLimitSeconds(skill));
        applyNormalizedGroups(allGroups, selectedPart);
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

  const handlePartNoteChange = useCallback((value) => {
    setPartNotes((currentNotes) => ({
      ...currentNotes,
      [currentPartTab]: value
    }));
  }, [currentPartTab]);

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

  const isPartTwo = currentPartTab === 2;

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
      <div className={`speaking-test__main ${isPartTwo ? 'speaking-test__main--part-two' : ''}`}>
        <div className={`speaking-test__content ${isPartTwo ? 'speaking-test__content--part-two' : ''} ${fontSize !== 'normal' ? `speaking-test__content--${fontSize}` : ''}`}>
          <div className="speaking-test__part-header">
            <h2 className="speaking-test__part-title">
              Speaking Part {currentPartTab}
            </h2>
          </div>

          <SpeakingInstruction content={currentPartInstruction} />

          {isPartTwo ? (
            <SpeakingPartTwo
              groups={currentPartGroups}
              note={partNotes[currentPartTab] || ''}
              onNoteChange={handlePartNoteChange}
              isRecording={isRecording}
              recordings={recordings}
              recordingDurations={recordingDurations}
              onStartRecording={startRecording}
              onStopRecording={stopRecording}
              onUpload={handleUpload}
            />
          ) : (
            <SpeakingDefaultPart
              groups={currentPartGroups}
              isRecording={isRecording}
              recordings={recordings}
              recordingDurations={recordingDurations}
              onStartRecording={startRecording}
              onStopRecording={stopRecording}
              onUpload={handleUpload}
            />
          )}
        </div>
      </div>

      {uploadModal.open && (
        <SpeakingUploadModal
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
