import api from '@/lib/axios';
import { isAdminPreviewMode, withAdminPreviewParams } from '../utils/adminPreview';

// Lấy danh sách exams
export const getExams = (params) => 
  api.get('/api/public/exams', { params });
// lấy ra chi tiết bộ đề
export const getExamsDetail = (id) => 
  api.get(`/api/public/exams_detail/${id}`);
// Lấy chi tiết exam
export const getExamById = (id, params) => 
  api.get(`/api/public/exams/${id}`, { params });

// Lấy chi tiết test
export const getTestById = (id, params) => 
  api.get(`/api/public/tests/${id}`, { params });

// Lấy danh sách skills
export const getSkills = (params) => 
  api.get('/api/public/skills', { params });

// Lấy chi tiết skill
export const getSkillById = (id, params) => 
  api.get(`/api/public/skills/${id}`, { params: withAdminPreviewParams(params) });

// Lấy chi tiết section
export const getSectionById = (id, params) => 
  api.get(`/api/public/sections/${id}`, { params: withAdminPreviewParams(params) });

// Lấy question group và questions
export const getQuestionGroup = (id, params) => 
  api.get(`/api/public/question-groups/${id}`, { params });

export const getQuestionsByGroup = (groupId, params) => 
  api.get(`/api/public/question-groups/${groupId}/questions`, { params });

// Lấy bộ đề exam collections
export const getExamCollections = (params) => 
  api.get('/api/public/exam-collections', { params });

export const getCollections = (params) => 
  api.get('/api/public/collections', { params });

// Lấy bộ lọc đề thi
export const getFilters = (params) => 
  api.get('/api/public/filters', { params });

export const getSectionFilters = (params) => 
  api.get('/api/public/section-filters', { params });

// Submit test result
export const submitTestResult = (data) => {
  if (isAdminPreviewMode()) {
    return Promise.reject(new Error('ADMIN_PREVIEW_MODE'));
  }

  return api.post('/api/test-results/submit', data);
};

// Save test draft (auto-save)
export const saveTestDraft = (data) => {
  if (isAdminPreviewMode()) {
    return Promise.resolve({ data: { success: true, preview: true } });
  }

  return api.post('/api/test-results/draft', data);
};

// Get test result by ID
export const getTestResult = (id) => 
  api.get(`/api/test-results/${id}`);

// Get exam history
export const getExamHistory = (skillType) => 
  api.get('/api/test-results', { 
    params: skillType ? { skill_type: skillType } : {} 
  });

