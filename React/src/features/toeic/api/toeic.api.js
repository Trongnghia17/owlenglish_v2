import api from '@/lib/axios';
import { withAdminPreviewParams } from '@/features/exams/utils/adminPreview';

// Lấy chi tiết skill
export const getSkillById = (id, params) => 
  api.get(`/api/public/skills/${id}`, { params: withAdminPreviewParams(params) });

// Lấy chi tiết section
export const getSectionById = (id, params) => 
  api.get(`/api/public/sections/${id}`, { params: withAdminPreviewParams(params) });
