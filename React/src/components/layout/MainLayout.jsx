import Sidebar from './Sidebar';
import { Outlet, useLocation } from 'react-router-dom';
import Topbar from './Topbar';
import Footer from './Footer';
import './MainLayout.css';

export default function MainLayout() {
  const location = useLocation();
  const pathname = location.pathname;

  // danh sách prefix của các route thuộc "users" — chỉnh theo project của bạn
  const userRoutePrefixes = [
    '/trang-ca-nhan',
    '/lich-su-lam-bai',
    '/lich-su-thanh-toan',
    '/lich-su-giao-dich-owl',
    '/lich-su-dang-nhap',
  ];

  const showSidebar = userRoutePrefixes.some((p) =>
    pathname.startsWith(p)
  );

  const isHome = pathname === '/';
  const isExam = ['/de-thi', '/bo-de', '/exam', '/test-result', '/toeic-']
    .some((prefix) => pathname.startsWith(prefix));
  const layoutType = isHome ? 'home' : showSidebar ? 'account' : isExam ? 'exam' : 'default';

  return (
    <div className={`main-layout main-layout--${layoutType}`}>
      {/* Header */}
      <Topbar />
      <div className={`main-body main-body--${layoutType} ${showSidebar ? 'with-sidebar' : 'full-width'}`}>
        {showSidebar && <Sidebar />}
        {/* Nội dung chính */}
        <div className={`main-content main-content--${layoutType} ${showSidebar ? 'with-sidebar-user' : 'full-width-user'}`}>
         <div className={`main-content__inner main-content__inner--${layoutType}`}>
           <Outlet />
         </div>
        </div>
      </div>

      {/* Footer */}
      <Footer />
    </div>
  );
}
