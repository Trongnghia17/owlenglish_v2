export const isAdminPreviewMode = () => {
  if (typeof window === 'undefined') return false;

  return new URLSearchParams(window.location.search).get('preview') === 'admin';
};
