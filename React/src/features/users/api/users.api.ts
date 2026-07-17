import axios from '@/lib/axios';
const VITE_API_LARAVEL_SERVER = import.meta.env.VITE_API_BASE_URL;
export const getMe = () => axios.get('/api/me');
export const getLearningOverview = async () => {
  const response = await axios.get('/api/user/learning-overview');
  return response.data;
};

export const updateProfile = async (formData: FormData) => {
  const response = await axios.post(
    `${VITE_API_LARAVEL_SERVER}/api/user/profile`,
    formData,
    {
      headers: {
        "Content-Type": "multipart/form-data",
      },
    }
  );

  return response.data;
};

export const sendContactOtp = async (type: 'email' | 'phone', value: string) => {
  const response = await axios.post('/api/user/contact/send-otp', { type, value });
  return response.data;
};

export const verifyContactOtp = async (type: 'email' | 'phone', value: string, otp: string) => {
  const response = await axios.post('/api/user/contact/verify-otp', { type, value, otp });
  return response.data;
};

export const getDeviceInfo = async () => {  
  const response = await axios.get(
    `${VITE_API_LARAVEL_SERVER}/api/user/login-history`
  );
  return response.data;
};

export const getStudentPayment = async () => {  
  const response = await axios.get(
    `${VITE_API_LARAVEL_SERVER}/api/user/student-payment`
  );
  return response.data;
};

export const deviceAction = async (data) => {  
  const response = await axios.post(
    `${VITE_API_LARAVEL_SERVER}/api/user/device/action`,
    data
  );
  return response.data;
};


