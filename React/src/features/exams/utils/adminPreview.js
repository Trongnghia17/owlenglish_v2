export const isAdminPreviewMode = () => {
  if (typeof window === 'undefined') return false;

  return new URLSearchParams(window.location.search).get('preview') === 'admin';
};

export const getAdminPreviewToken = () => {
  if (typeof window === 'undefined') return null;

  return new URLSearchParams(window.location.search).get('preview_token');
};

export const withAdminPreviewParams = (params) => {
  if (!isAdminPreviewMode()) return params;

  const previewParams = {
    ...(params || {}),
    preview: 'admin',
  };
  const token = getAdminPreviewToken();

  if (token) {
    previewParams.preview_token = token;
  }

  return previewParams;
};
