import { useState, useEffect, useRef } from 'react';
import { useNavigate, useParams } from 'react-router-dom';
import { getSectionFilters, getFilters, getCollections } from '../api/exams.api';
import './OnlineExamLibrary.css';
import muiten from "../../../assets/images/u_len.svg";
import trangdau from "../../../assets/images/u_arrow-left.svg";
import trangcuoi from "../../../assets/images/u_arrow-right.svg";
import Loading from '../../../components/common/Loading';
import WritingIcon from '@/assets/images/exam-writing.png';
import ListeningIcon from '@/assets/images/exam-listening.png';
import ReadingIcon from '@/assets/images/exam-reading.png';
import SpeakingIcon from '@/assets/images/exam-speaking.png';
import Line_Graph from '@/assets/images/Line_Graph.svg';
import Bar_Chart from '@/assets/images/Bar_Chart.svg';
import Pie_Chart from '@/assets/images/Pie_Chart.svg';
import Table from '@/assets/images/Table.svg';
import Mixed_Graph from '@/assets/images/Mixed_Graph.svg';
import Map from '@/assets/images/Map.svg';
import Process from '@/assets/images/Process.svg';
import Arrow from '@/assets/images/arrow_tim.svg';
import img_default from '@/assets/images/img_default.png';

function RoundedSelect({ value, options, onChange, ariaLabel }) {
  const [open, setOpen] = useState(false);
  const rootRef = useRef(null);
  const selectedOption = options.find(option => String(option.value) === String(value)) || options[0];

  useEffect(() => {
    const closeOnOutsideClick = (event) => {
      if (!rootRef.current?.contains(event.target)) setOpen(false);
    };
    const closeOnEscape = (event) => {
      if (event.key === 'Escape') setOpen(false);
    };
    document.addEventListener('mousedown', closeOnOutsideClick);
    document.addEventListener('keydown', closeOnEscape);
    return () => {
      document.removeEventListener('mousedown', closeOnOutsideClick);
      document.removeEventListener('keydown', closeOnEscape);
    };
  }, []);

  return (
    <div ref={rootRef} className={`online-exam-library__custom-select${open ? ' is-open' : ''}`}>
      <button type="button" className="online-exam-library__custom-select-trigger"
        aria-label={ariaLabel} aria-haspopup="listbox" aria-expanded={open}
        onClick={() => setOpen(current => !current)}>
        <span>{selectedOption?.label}</span>
        <svg viewBox="0 0 20 20" aria-hidden="true">
          <path d="m5 7.5 5 5 5-5" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" />
        </svg>
      </button>
      {open && (
        <div className="online-exam-library__custom-select-menu" role="listbox" aria-label={ariaLabel}>
          {options.map(option => {
            const selected = String(option.value) === String(value);
            return (
              <button type="button" role="option" aria-selected={selected} key={option.value}
                className={`online-exam-library__custom-select-option${selected ? ' is-selected' : ''}`}
                onClick={() => { onChange(option.value); setOpen(false); }}>
                <span>{option.label}</span>
                {selected && <span className="online-exam-library__custom-select-check">✓</span>}
              </button>
            );
          })}
        </div>
      )}
    </div>
  );
}

export default function OnlineExamLibrary() {
  const navigate = useNavigate();
  const [loading, setLoading] = useState(true);
  const [skills, setSkills] = useState([]);
  const [searchQuery, setSearchQuery] = useState('');
  const [selectedTask, setSelectedTask] = useState('all');
  const [sortBy, setSortBy] = useState('newest');
  const [filters, setFilters] = useState({
    skillType: [],
    difficulty: [],
  });
  const [pagination, setPagination] = useState({
    current_page: 1,
    last_page: 1,
  });
  const [collections, setCollections] = useState([]);
  const LEVEL_META = {
    easy: {
      label: 'Dễ',
      color: '#35A815',
    },
    medium: {
      label: 'Trung bình',
      color: '#F0A931',
    },
    hard: {
      label: 'Khó',
      color: '#F05052',
    },
  };
  const { examType } = useParams();
  const [filtersSidebar, setFiltersSidebar] = useState([]);
  const [collectionIds, setCollectionIds] = useState([]);
  const [selectedLevel, setSelectedLevel] = useState('all');
  const [selectedFilterIds, setSelectedFilterIds] = useState([]);
  const onSelectFilter = (filterId) => {
    setSelectedFilterIds(prev =>
      prev.includes(filterId)
        ? prev.filter(id => id !== filterId)
        : [...prev, filterId]
    );
  };
  const SKILL_META = {
    writing: {
      icon: WritingIcon,
      colorClass: 'sidebar-item__toggle--writing',
      itemIcons: {
        'Line Graph': Line_Graph,
        'Bar Chart': Bar_Chart,
        'Pie Chart': Pie_Chart,
        'Table': Table,
        'Mixed Graph': Mixed_Graph,
        'Map': Map,
        'Process': Process,
      },
    },
    listening: {
      icon: ListeningIcon,
      colorClass: 'sidebar-item__toggle--listening',
    },
    reading: {
      icon: ReadingIcon,
      colorClass: 'sidebar-item__toggle--reading',
    },
    speaking: {
      icon: SpeakingIcon,
      colorClass: 'sidebar-item__toggle--speaking',
    },
  };

  const [expandedGroups, setExpandedGroups] = useState({});

  const toggleGroup = (key) => {
    setExpandedGroups(prev => ({
      ...prev,
      [key]: !prev[key],
    }));
  };

  useEffect(() => {
    fetchSkills(1);
  }, [
    examType,
    collectionIds,
    selectedLevel,
    searchQuery,
    selectedFilterIds,
    sortBy
  ]);

  useEffect(() => {
    fetchFilters();
  }, [examType]);

  const fetchFilters = async () => {
    try {
      const res = await getFilters({ type: examType });
      if (res.data.success) {
        setFiltersSidebar(res.data.data);
      }
    } catch (e) {
      console.error(e);
    }
  };

  const fetchCollections = async () => {
    try {
      const res = await getCollections({ type: examType });
      if (res.data.success) {
        setCollections(res.data.data);
      }
    } catch (e) {
      console.error(e);
    }
  };

  useEffect(() => {
    fetchCollections();
  }, [examType]);


  const fetchSkills = async (page = 1) => {
    if (!examType) return;

    try {
      setLoading(true);

      const params = {
        type: examType,
        page,
        sort: sortBy,
      };

      if (collectionIds.length > 0) {
        params.collectionIds = collectionIds;
      }

      if (selectedLevel !== 'all') {
        params.level = selectedLevel;
      }

      if (searchQuery) {
        params.search = searchQuery;
      }

      if (selectedFilterIds.length > 0) {
        params.filters = selectedFilterIds;
      }

      const response = await getSectionFilters(params);

      if (response.data.success) {
        // const skillsData = response.data.data.data || response.data.data;
        const paginated = response.data.data;
        setSkills(paginated.data);
        setPagination({
          current_page: paginated.current_page,
          last_page: paginated.last_page,
        });

      }
    } catch (error) {
      console.error('Error fetching skills:', error);
    } finally {
      setLoading(false);
    }
  };


  const handleFilterChange = (filterType, value) => {
    setFilters(prev => ({
      ...prev,
      [filterType]: prev[filterType].includes(value)
        ? prev[filterType].filter(v => v !== value)
        : [...prev[filterType], value]
    }));
  };
  const handleTakeExam = ({ examId, skillId, sectionId, skillType }) => {
    if (!examId || !skillId || !sectionId || !skillType) return;
    if (examType === 'ielts') {
      navigate(
        `/exam/section/${skillId}/${sectionId}/test/${skillType}`,
        {
          state: {
            examId,
            skillId,
            sectionId,
            skillType,
            examType,
          },
        }
      );
      return;
    }
    if (examType === 'toeic') {
      navigate(
        `/toeic-${skillType}/${skillId}/${sectionId}`,
        {
          state: {
            examId,
            skillId,
            sectionId,
            skillType,
            examType,
          },
        }
      );
    }
  };






  return (
    <div className="online-exam-library online-exam-library--exam-package">
      {/* Header (giữ nguyên) */}
      <div className="online-exam-library__header-wrapper">
        {/* Breadcrumb (giữ nguyên) */}
        <div className="online-exam-library__breadcrumb">
          <span className="online-exam-library__breadcrumb-item" onClick={() => navigate('/')}>Trang chủ</span>
          <span className="online-exam-library__breadcrumb-separator"><svg xmlns="http://www.w3.org/2000/svg" width="16"
            height="16" viewBox="0 0 16 16" fill="none">
            <path
              d="M10.3602 7.52685L6.58682 3.76019C6.52484 3.6977 6.45111 3.64811 6.36987 3.61426C6.28863 3.58041 6.20149 3.56299 6.11348 3.56299C6.02548 3.56299 5.93834 3.58041 5.8571 3.61426C5.77586 3.64811 5.70213 3.6977 5.64015 3.76019C5.51598 3.8851 5.44629 4.05406 5.44629 4.23019C5.44629 4.40631 5.51598 4.57528 5.64015 4.70019L8.94015 8.03352L5.64015 11.3335C5.51598 11.4584 5.44629 11.6274 5.44629 11.8035C5.44629 11.9796 5.51598 12.1486 5.64015 12.2735C5.70189 12.3365 5.77552 12.3866 5.85677 12.421C5.93802 12.4553 6.02528 12.4732 6.11348 12.4735C6.20169 12.4732 6.28894 12.4553 6.37019 12.421C6.45144 12.3866 6.52507 12.3365 6.58682 12.2735L10.3602 8.50685C10.4278 8.44443 10.4818 8.36866 10.5188 8.28433C10.5557 8.19999 10.5748 8.10892 10.5748 8.01685C10.5748 7.92479 10.5557 7.83372 10.5188 7.74938C10.4818 7.66505 10.4278 7.58928 10.3602 7.52685Z"
              fill="#6D6D6D" />
          </svg></span>
          <span className="online-exam-library__breadcrumb-item online-exam-library__breadcrumb-item--active">Đề thi <span className="text-up-text">{examType}</span></span>
        </div>

        <div className="online-exam-library__header-top">
          <h1 className="online-exam-library__title">Đề thi <span className="text-up-text">{examType}</span></h1>
          <div className="online-exam-library__header-controls">
            <div className="online-exam-library__search">
              <svg
                className="online-exam-library__search-icon"
                fill="none"
                stroke="currentColor"
                viewBox="0 0 24 24"
              >
                <path
                  strokeLinecap="round"
                  strokeLinejoin="round"
                  strokeWidth={2}
                  d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"
                />
              </svg>
              <input
                type="text"
                className="online-exam-library__search-input"
                placeholder="Tìm kiếm"
                value={searchQuery}
                onChange={(e) => setSearchQuery(e.target.value)}
              />
            </div>
            <div className="exam-library__filter-collection online-exam-library__sort-wrapper">
              <RoundedSelect ariaLabel="Chọn bộ đề thi" value={collectionIds[0] || 'all'}
                options={[{ value: 'all', label: 'Đề thi' }, ...collections.map(col => ({ value: col.id, label: col.name }))]}
                onChange={(value) => setCollectionIds(value === 'all' ? [] : [Number(value)])} />
            </div>

            <div className="exam-library__filter-level online-exam-library__sort-wrapper">
              <RoundedSelect ariaLabel="Chọn mức độ" value={selectedLevel}
                options={[{ value: 'all', label: 'Mức độ' }, { value: 'easy', label: 'Dễ' },
                  { value: 'medium', label: 'Vừa' }, { value: 'hard', label: 'Khó' }]}
                onChange={setSelectedLevel} />
            </div>
            <div className="online-exam-library__sort">
              <div className="online-exam-library__sort-wrapper">
                <RoundedSelect ariaLabel="Sắp xếp đề thi" value={sortBy}
                  options={[{ value: 'newest', label: 'Mới nhất' }, { value: 'oldest', label: 'Cũ nhất' },
                    { value: 'name', label: 'Tên A-Z' }]}
                  onChange={setSortBy} />
              </div>
            </div>
          </div>
        </div>
      </div>

      <div className="online-exam-library__content">
        {/* Main Content */}
        <main className="online-exam-library__main">
          <div className='exam-package-container online-exam-library__content'>
            <aside className="exam-sidebar">
              {filtersSidebar.map(skill => {
                const meta = SKILL_META[skill.slug];

                return (
                  <div key={skill.id} className="exam-skill">

                    {/* ===== Skill header ===== */}
                    <div className="exam-skill-header">
                      <img src={meta.icon} alt={skill.name} />
                      <span>{skill.name}</span>
                    </div>

                    {/* ===== Groups ===== */}
                    {skill.children.map(group => {
                      const key = `${skill.id}-${group.id}`;
                      const open = expandedGroups[key];

                      return (
                        <div key={group.id} className={`exam-group ${meta.colorClass}`}>

                          {/* Group header */}
                          <button
                            className={`exam-group-header ${open ? 'open' : ''}`}
                            onClick={() => toggleGroup(key)}
                          >
                            <span>{group.name}</span>
                            <img
                              src={muiten}
                              alt="muiten"
                              className={`arrow ${open ? 'up' : 'down'}`}
                            />
                          </button>

                          {/* Group items */}
                          {open && (
                            <div className="exam-group-content">
                              {group.children.map(item => (
                                <div
                                  key={item.id}
                                  className={`exam-group-item ${selectedFilterIds.includes(item.id) ? 'active' : ''
                                    }`}
                                  onClick={() => onSelectFilter(item.id)}
                                >
                                  <span className="item-title">
                                    {skill.slug === 'writing' &&
                                      meta.itemIcons?.[item.name] && (
                                        <img
                                          src={meta.itemIcons[item.name]}
                                          alt={item.name}
                                          className="item-con-icon"
                                        />
                                      )}

                                    {item.name}
                                  </span>
                                </div>

                              ))}
                            </div>
                          )}
                        </div>
                      );
                    })}
                  </div>
                );
              })}
            </aside>

            <div className='online-exam-library__right'>
              <div className="online-exam-library__grid">
                {loading ? (
                  <div className="online-exam-library__loading">
                    <Loading />
                  </div>
                ) : skills.length === 0 ? (
                  <div className="online-exam-library__empty">
                    Không có bài thi nào
                  </div>
                ) : (
                  skills.map(skill => (
                    <div
                      key={skill.id}
                      className="online-exam-library__card"
                      onClick={() => {
                        handleTakeExam({
                          examId: skill.exam_id,
                          skillId: skill.skill?.id,
                          sectionId: skill.id,
                          skillType: skill.skill?.skill_type,
                        });
                      }}
                    >
                      <img
                        src={`${import.meta.env.VITE_API_BASE_URL}/storage/${skill.skill_image}`}
                        alt={skill.title}
                        className="online-exam-library__card-image"
                        onError={(e) => {
                          e.currentTarget.src = img_default;
                        }}
                      />
                      <div className="online-exam-library__card-content">
                        <h3 className="online-exam-library__card-title">{skill.title}</h3>
                        <div className="online-exam-library__card-subtitle">
                          <strong>Tiến trình:</strong> <span> <span className="text-up-text">{examType} {skill.skill?.skill_type} </span></span>
                        </div>
                        {skill.level && (
                          <div
                            className="exam-level-badge"
                          >
                            <span className='level-mucdo'>Mức độ: </span>  <span className='level-label' style={{ color: LEVEL_META[skill.level]?.color }}>{LEVEL_META[skill.level]?.label}</span>
                          </div>
                        )}
                        <div className="online-exam-library__card-footer">
                          <button
                            className="online-exam-library__card-button"
                            onClick={(e) => {
                              e.stopPropagation();
                              handleTakeExam({
                                examId: skill.exam_id,
                                skillId: skill.skill?.id,
                                sectionId: skill.id,
                                skillType: skill.skill?.skill_type,
                              });
                            }}
                          >
                            Thi ngay
                            <span className="online-exam-library__card-arrow">
                              <img src={Arrow} alt="Arrow" />
                            </span>
                          </button>
                        </div>
                      </div>
                    </div>
                  ))
                )}
              </div>

              <div className="exam-collection-library__pagination-wrapper">
                {pagination.last_page > 1 && (
                  <div className="exam-pagination">
                    {/* Prev */}
                    <button
                      className="page-btn page-btn--prev"
                      disabled={pagination.current_page === 1}
                      onClick={() => fetchSkills(1)}
                    >
                      <img src={trangdau} alt="" />  <span>Trang đầu</span>
                    </button>

                    <div className="page-numbers">
                      {Array.from({ length: pagination.last_page }, (_, i) => i + 1)
                        .filter(page =>
                          page === 1 ||
                          page === pagination.last_page ||
                          Math.abs(page - pagination.current_page) <= 1
                        )
                        .map((page, index, arr) => (
                          <>
                            {index > 0 && page - arr[index - 1] > 1 && (
                              <span className="page-dots">...</span>
                            )}

                            <button
                              key={page}
                              className={`page-btn ${page === pagination.current_page ? 'active' : ''}`}
                              onClick={() => fetchSkills(page)}
                            >
                              {page}
                            </button>
                          </>
                        ))}
                    </div>

                    {/* Next */}
                    <button
                      className="page-btn page-btn--next"
                      disabled={pagination.current_page === pagination.last_page}
                      onClick={() => fetchSkills(pagination.last_page)}
                    >
                      <span>Trang cuối</span> <img src={trangcuoi} alt="" />
                    </button>
                  </div>
                )}

              </div>
            </div>

          </div>
        </main>
      </div>
    </div>
  );
}
