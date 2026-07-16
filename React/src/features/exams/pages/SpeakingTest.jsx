import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { useParams, useNavigate, useLocation } from 'react-router-dom';
import TestLayout from '../components/TestLayout';
import SpeakingDefaultPart from '../components/speaking/SpeakingDefaultPart';
import SpeakingInstruction from '../components/speaking/SpeakingInstruction';
import SpeakingPartTwo from '../components/speaking/SpeakingPartTwo';
import SpeakingUploadModal from '../components/speaking/SpeakingUploadModal';
import { getSectionById, getSkillById, submitTestResult } from '../api/exams.api';
import { createSpeakingSubmissionAnswers } from '../utils/speakingFeedback';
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
  const location = useLocation();
  const examData = location.state?.examData || null;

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
  const [recordingBlobs, setRecordingBlobs] = useState({});
  const [uploadedFiles, setUploadedFiles] = useState({});
  const [isRecording, setIsRecording] = useState({});
  const [recordingDurations, setRecordingDurations] = useState({});
  const [partNotes, setPartNotes] = useState({});
  const [submitting, setSubmitting] = useState(false);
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

  const saveRecording = useCallback((questionId, audioUrl, audioBlob = null) => {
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
    setRecordingBlobs((currentBlobs) => ({
      ...currentBlobs,
      [questionId]: audioBlob
    }));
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
        setRecordingBlobs({});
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

        if (sectionId) {
          const [skillResponse, sectionResponse] = await Promise.all([
            getSkillById(skillId),
            getSectionById(sectionId, { with_questions: true })
          ]);

          const skill = skillResponse.data?.data || skillResponse.data;
          const selectedSection = sectionResponse.data?.data || sectionResponse.data;

          if (!selectedSection) {
            throw new Error('Không tìm thấy section Speaking');
          }

          const selectedPart = inferSpeakingPartNumber(selectedSection, 1);
          const normalized = normalizeSpeakingSection(selectedSection, selectedPart, 1);

          setSkillData(skill);
          setSectionData(selectedSection);
          setTimeRemaining(
            selectedSection?.time_limit
              ? getSpeakingTimeLimitSeconds(selectedSection)
              : getSpeakingTimeLimitSeconds(skill)
          );
          applyNormalizedGroups(normalized.groups, selectedPart);
          return;
        }

        if (skillId) {
          const response = await getSkillById(skillId, { with_sections: true });
          const skill = response.data?.data || response.data;
          const sections = skill?.sections || [];
          const allGroups = [];
          let nextQuestionNumber = 1;

          if (sections.length === 0) {
            throw new Error('Không tìm thấy section Speaking');
          }

          sections.forEach((section, sectionIndex) => {
            const partNumber = inferSpeakingPartNumber(section, sectionIndex + 1);
            const normalized = normalizeSpeakingSection(section, partNumber, nextQuestionNumber);

            allGroups.push(...normalized.groups);
            nextQuestionNumber = normalized.nextQuestionNumber;
          });

          setSkillData(skill);
          setSectionData(null);
          setTimeRemaining(getSpeakingTimeLimitSeconds(skill));
          applyNormalizedGroups(allGroups, allGroups[0]?.part || 1);
          return;
        }

        throw new Error('Không tìm thấy dữ liệu Speaking');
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

        saveRecording(questionId, audioUrl, audioBlob);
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

  const handleSubmit = async () => {
    if (submitting) return;

    try {
      setSubmitting(true);

      const answersArray = createSpeakingSubmissionAnswers({
        groups: questionGroups,
        recordings,
        uploadedFiles,
        partNotes
      });
      const allQuestionIds = answersArray.map((answer) => answer.question_id);

      if (allQuestionIds.length === 0) {
        alert('Bài speaking này chưa có câu hỏi để nộp.');
        return;
      }

      const configuredTimeLimit = sectionData?.time_limit
        ? getSpeakingTimeLimitSeconds(sectionData)
        : getSpeakingTimeLimitSeconds(skillData);
      const totalQuestions = questionGroups.reduce(
        (total, group) => total + group.questions.reduce(
          (sum, question) => sum + (question.questionSpan || 1),
          0
        ),
        0
      );
      const questionSpans = new Map(
        questionGroups.flatMap((group) =>
          group.questions.map((question) => [question.id, question.questionSpan || 1])
        )
      );
      const answeredQuestions = answersArray.reduce((total, answer) =>
        total + (String(answer.answer ?? '').trim() !== ''
          ? (questionSpans.get(answer.local_question_id) || 1)
          : 0), 0);
      const submitPayload = new FormData();

      submitPayload.append('skill_id', skillData?.id || (skillId ? parseInt(skillId, 10) : ''));
      submitPayload.append('section_id', sectionData?.id || (sectionId ? parseInt(sectionId, 10) : ''));
      submitPayload.append('test_id', examData?.id || '');
      submitPayload.append('time_spent', Math.max(0, configuredTimeLimit - timeRemaining));
      submitPayload.append('total_questions', totalQuestions);
      submitPayload.append('answered_questions', answeredQuestions);
      allQuestionIds.forEach((questionId, index) => {
        submitPayload.append(`all_question_ids[${index}]`, questionId);
      });
      answersArray.forEach((answer, index) => {
        const localQuestionId = answer.local_question_id;
        const audioFile = recordingBlobs[localQuestionId] || uploadedFiles[localQuestionId] || null;
        const audioFileName = uploadedFiles[localQuestionId]?.name || `speaking-question-${answer.question_id}.webm`;

        submitPayload.append(`answers[${index}][question_id]`, answer.question_id);
        submitPayload.append(`answers[${index}][answer]`, answer.answer || '');

        if (audioFile) {
          submitPayload.append(`answers[${index}][audio_file]`, audioFile, audioFileName);
        }

        (answer.answer_sections || []).forEach((section, sectionIndex) => {
          submitPayload.append(`answers[${index}][answer_sections][${sectionIndex}][key]`, section.key || '');
          submitPayload.append(`answers[${index}][answer_sections][${sectionIndex}][label]`, section.label || '');
          submitPayload.append(`answers[${index}][answer_sections][${sectionIndex}][order]`, section.order || sectionIndex + 1);
          submitPayload.append(`answers[${index}][answer_sections][${sectionIndex}][answer]`, section.answer || '');
        });
      });

      const response = await submitTestResult(submitPayload);

      if (response.data.success) {
        navigate(`/test-result/${response.data.data.id}`);
        return;
      }

      throw new Error(response.data.message || 'Không thể nộp bài');
    } catch (error) {
      console.error('Error submitting speaking test:', error);
      alert('Có lỗi xảy ra khi nộp bài. Vui lòng thử lại.');
    } finally {
      setSubmitting(false);
    }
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
    setRecordingBlobs((currentBlobs) => ({
      ...currentBlobs,
      [uploadModal.questionId]: null
    }));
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
  const usesPartCardLayout = currentPartTab === 1 || isPartTwo;

  return (
    <TestLayout
      testTypeExam="speaking"
      examData={examData}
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
      <div className={`speaking-test__main ${usesPartCardLayout ? 'speaking-test__main--part-two' : ''}`}>
        <div className={`speaking-test__content ${usesPartCardLayout ? 'speaking-test__content--part-two' : ''} ${fontSize !== 'normal' ? `speaking-test__content--${fontSize}` : ''}`}>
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
