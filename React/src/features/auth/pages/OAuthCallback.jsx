import { useEffect } from 'react';
import { useNavigate, useSearchParams } from 'react-router-dom';
import useAuth from '@/features/auth/store/auth.store';
import { getMe } from '@/features/users/api/users.api';

export default function OAuthCallback() {
  const [sp] = useSearchParams();
  const nav = useNavigate();
  const { setToken, setUser, setDeviceId } = useAuth();

  useEffect(() => {
    (async () => {
      const token = sp.get('token');
      const deviceId = sp.get('device_id');
      if (!token) {
        nav('/login?error=missing_token', { replace: true });
        return;
      } 
      try {
        setToken(token);
        const me = await getMe(); 
        setUser(me.data);
        if (deviceId) setDeviceId(deviceId);
        nav('/', { replace: true });
      } catch {
        setToken(null);
        setUser(null);
        nav('/login?error=bad_token', { replace: true });
      }
    })();
  }, [sp, nav, setToken, setUser, setDeviceId]);

  return <div style={{ textAlign:'center', padding:40 }}>Đang đăng nhập…</div>;
}
