import { useCallback, useEffect, useState } from 'react';
import { useNavigate } from 'react-router-dom';
import { getSkillById } from '../api/exams.api';
import './SelectExamModeModal.css';
import readingIcon from '@/assets/images/exam-reading.png';
import listeningIcon from '@/assets/images/exam-listening.png';
import writingIcon from '@/assets/images/exam-writing.png';
import speakingIcon from '@/assets/images/exam-speaking.png';
import Loading from '../../../components/common/Loading';

const parseMetadata = (metadata) => {
  if (!metadata) return {};
  if (typeof metadata === 'object') return metadata;

  try {
    return JSON.parse(metadata);
  } catch {
    return {};
  }
};

const toPartNumber = (value) => {
  if (value === null || value === undefined || value === '') return null;

  const match = String(value).match(/\d+/);
  const partNumber = Number(match?.[0] ?? value);

  return Number.isFinite(partNumber) && partNumber > 0 ? partNumber : null;
};

const getSpeakingPartNumber = (section, fallbackPart) => {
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

const removeSpeakingPartPrefix = (value = '') =>
  String(value || '')
    .replace(/^\s*(speaking\s*)?part\s*\d+\s*[:.-]?\s*/i, '')
    .trim();

const getSpeakingTopicTitle = (section) => {
  const metadata = parseMetadata(section?.metadata);
  const topicFilter = Array.isArray(section?.filters)
    ? section.filters.find((filter) => {
        const name = String(filter?.name || '').trim();
        return name &&
          !/^speaking$/i.test(name) &&
          !/^part\s*\d+$/i.test(name) &&
          !/^section\s*\d+$/i.test(name) &&
          !/^passage\s*\d+$/i.test(name);
      })
    : null;

  return (
    metadata.topic ||
    metadata.title ||
    topicFilter?.name ||
    removeSpeakingPartPrefix(section?.title)
  );
};

export default function SelectExamModeModal({ isOpen, onClose, skill, examType }) {
  const navigate = useNavigate();
  const [skillDetails, setSkillDetails] = useState(null);
  const [loading, setLoading] = useState(false);
  const SKILL_ICONS = {
    'reading': readingIcon,
    'listening': listeningIcon,
    'writing': writingIcon,
    'speaking': speakingIcon,
  };

  const getSkillType = () => {
    const apiSkillType = (skillDetails?.skill_type || skill?.skill_type || '').toLowerCase();
    if (apiSkillType) return apiSkillType;

    const skillName = (skill?.name || '').toLowerCase();
    if (skillName.includes('reading')) return 'reading';
    if (skillName.includes('writing')) return 'writing';
    if (skillName.includes('speaking')) return 'speaking';
    if (skillName.includes('listening')) return 'listening';

    return 'reading';
  };

  const fetchSkillDetails = useCallback(async () => {
    if (!skill?.id) return;

    try {
      setLoading(true);
      const response = await getSkillById(skill.id, { with_sections: true });
      if (response.data.success) {
        setSkillDetails(response.data.data);
      }
    } catch (error) {
      console.error('Error fetching skill details:', error);
    } finally {
      setLoading(false);
    }
  }, [skill?.id]);

  useEffect(() => {
    if (isOpen) {
      document.body.style.overflow = 'hidden';
      fetchSkillDetails();
    } else {
      document.body.style.overflow = 'unset';
    }
    return () => {
      document.body.style.overflow = 'unset';
    };
  }, [fetchSkillDetails, isOpen]);

  if (!isOpen || !skill) return null;

  // Láº¥y sections tá»« skillDetails hoáº·c fallback vá» array rá»—ng
  const sections = skillDetails?.sections || [];
  const skillType = getSkillType();
  const isSpeakingSkill = skillType === 'speaking';

  const handleOverlayClick = (e) => {
    if (e.target === e.currentTarget) {
      onClose();
    }
  };

  const handleFullTestClick = () => {
    // Tạo exam data cho full test
    const examData = {
      name: `${skill.name} - Full Test`,
      duration: getTotalQuestions(),
      questionCount: sections.length,
      timeLimit: skill.time_limit || 60,
      questionTypes: 'True / False / Not given, Short Answer, Matching Heading, Yes / No / Not Given, Flowchart Answer, Single Answer',
      skillType
    };

    // Navigate đến trang hướng dẫn với state
    navigate(`/exam/instructions/${skill.id}`, {
      state: { examData, examType }
    });
  };

  const handleSectionClick = (section) => {
    const matchedSectionIndex = sections.findIndex((item) => String(item.id) === String(section.id));
    const sectionIndex = matchedSectionIndex >= 0 ? matchedSectionIndex : 0;
    const sectionLabel = getPracticeItemLabel(section, sectionIndex);

    // Tạo exam data cho section
    const examData = {
      name: `${skill.name} - ${sectionLabel}`,
      duration: getSectionQuestionCount(section),
      questionCount: 1,
      timeLimit: Math.round((skill.time_limit || 60) / Math.max(sections.length, 1)),
      questionTypes: 'True / False / Not given, Short Answer, Matching Heading, Yes / No / Not Given, Flowchart Answer, Single Answer',
      skillType,
      partLabel: isSpeakingSkill ? sectionLabel : undefined
    };

    // Navigate đến trang hướng dẫn với state
    navigate(`/exam/instructions/${skill.id}/${section.id}`, {
      state: { examData, examType }
    });
  };

  // Tính tổng số câu hỏi từ tất cả sections
  const getTotalQuestions = () => {
    if (!sections.length) return 0;
    return sections.reduce((total, section) => {
      // Đếm số câu hỏi từ question groups
      const groupQuestions = section.question_groups?.reduce((sum, group) => {
        return sum + (group.questions?.length || 0);
      }, 0) || 0;

      // Đếm số câu hỏi trực tiếp (cho writing)
      const directQuestions = section.questions?.length || 0;

      return total + groupQuestions + directQuestions;
    }, 0);
  };

  // Tính số câu hỏi cho một section
  const getSectionQuestionCount = (section) => {
    const groupQuestions = section.question_groups?.reduce((sum, group) => {
      return sum + (group.questions?.length || 0);
    }, 0) || 0;

    const directQuestions = section.questions?.length || 0;

    return groupQuestions + directQuestions;
  };

  const currentSkillIcon = SKILL_ICONS[skill.skill_type] || speakingIcon;

  const getPracticeItemLabel = (section, index) => {
    if (!isSpeakingSkill) {
      return section.title || `Section ${index + 1}`;
    }

    return `Part ${getSpeakingPartNumber(section, index + 1)}`;
  };

  const getPracticeItemTopic = (section) =>
    isSpeakingSkill ? getSpeakingTopicTitle(section) : '';

  return (
    <div className="select-exam-modal-overlay" onClick={handleOverlayClick}>
      <div className="select-exam-modal">
        <button className="select-exam-modal__close" onClick={onClose}>
          <svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none">
            <path d="M18 6L6 18M6 6L18 18" stroke="currentColor" strokeWidth="2" strokeLinecap="round" strokeLinejoin="round" />
          </svg>
        </button>

        <div className="select-exam-modal__header">
          <div className="select-exam-modal__title-wrapper">
            <img
              src={currentSkillIcon}
              alt={skill.name}
              className="select-exam-modal__title-icon"
            />
            <div className="select-exam-modal__title-content">
              <h2 className="select-exam-modal__title">{skill.name}</h2>
              <p className="select-exam-modal__subtitle">Hãy chọn chế độ bạn muốn làm</p>
            </div>
          </div>
        </div>

        <div className="select-exam-modal__content">
          {loading ? (
             <Loading />
          ) : (
            <>
              {/* Full Test Mode */}
              {!isSpeakingSkill && (
                <div className="select-exam-modal__section">
                  <div className="select-exam-modal__section-header">
                    <div>
                      <h3 className="select-exam-modal__section-title">Mô phỏng thi thật</h3>
                      <p className="select-exam-modal__section-description">
                        Bạn sẽ làm 1 lần toàn bộ bài thi
                      </p>
                    </div>
                    <button
                      className="select-exam-modal__button"
                      onClick={handleFullTestClick}
                    >
                      Thi ngay
                      <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none">
                        <path d="M3.33334 8H12.6667M12.6667 8L8.00001 3.33333M12.6667 8L8.00001 12.6667" stroke="white" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
                      </svg>
                    </button>
                  </div>
                </div>
              )}

              {/* Practice Mode */}
              {sections.length > 0 && (
                <div className="select-exam-modal__section select-exam-modal__section--practice">
                  <h3 className="select-exam-modal__section-title">Luyện tập</h3>
                  <p className="select-exam-modal__section-description">Chọn phần bạn muốn làm</p>

                  <div className="select-exam-modal__sections-list">
                    {sections.map((section, index) => (
                      <div key={section.id} className="select-exam-modal__section-item">
                        <div className="select-exam-modal__section-info">
                          <span className="select-exam-modal__section-name">
                            {getPracticeItemLabel(section, index)}
                            {getSectionQuestionCount(section) > 0 &&
                              ` | ${getSectionQuestionCount(section)} câu làm thử`
                            }
                          </span>
                          {getPracticeItemTopic(section) && (
                            <span className="select-exam-modal__section-topic">
                              {getPracticeItemTopic(section)}
                            </span>
                          )}
                        </div>
                        <button
                          className="select-exam-modal__button"
                          onClick={() => handleSectionClick(section)}
                        >
                          Thi ngay
                          <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 16 16" fill="none">
                            <path d="M3.33334 8H12.6667M12.6667 8L8.00001 3.33333M12.6667 8L8.00001 12.6667" stroke="white" strokeWidth="1.5" strokeLinecap="round" strokeLinejoin="round" />
                          </svg>
                        </button>
                      </div>
                    ))}
                  </div>
                </div>
              )}
            </>
          )}
        </div>
      </div>
    </div>
  );
}
