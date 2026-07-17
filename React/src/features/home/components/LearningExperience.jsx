import { useEffect, useState } from 'react';
import { Link } from 'react-router-dom';
import useAuth from '@/features/auth/store/auth.store';
import { getLearningOverview } from '@/features/users/api/users.api';

const skillColors = {
  Listening: '#13b981',
  Writing: '#F97066',
  Reading: '#6920E0',
  Speaking: '#f2a93b',
};

export default function LearningExperience() {
  const { token, initialized } = useAuth();
  const [overview, setOverview] = useState(null);
  const [loading, setLoading] = useState(true);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    if (!initialized) return;
    if (!token) {
      setLoading(false);
      setOverview(null);
      return;
    }

    let active = true;
    setLoading(true);
    getLearningOverview()
      .then(data => active && setOverview(data))
      .catch(() => active && setFailed(true))
      .finally(() => active && setLoading(false));
    return () => { active = false; };
  }, [token, initialized]);

  const renderPanelContent = () => {
    if (loading) {
      return <div className="learning-panel-state"><span className="learning-spinner" /><strong>Đang tải tiến độ học tập...</strong></div>;
    }

    if (!token) {
      return (
        <div className="learning-panel-state learning-panel-state--guest">
          <span className="learning-state-icon">✦</span>
          <h3>Đăng nhập để theo dõi hành trình học</h3>
          <p>Lưu kết quả, tiếp tục bài đang làm và xem tiến bộ của bạn sau mỗi lần luyện tập.</p>
          <div className="learning-state-actions"><Link to="/login">Đăng nhập</Link><Link to="/register" className="is-outline">Tạo tài khoản</Link></div>
        </div>
      );
    }

    if (failed) {
      return <div className="learning-panel-state"><span className="learning-state-icon">↻</span><h3>Chưa tải được dữ liệu</h3><p>Tiến độ của bạn vẫn được lưu. Hãy tải lại trang để thử lại.</p></div>;
    }

    if (overview?.state === 'empty') {
      return (
        <div className="learning-panel-state">
          <span className="learning-state-icon">✓</span>
          <h3>Chào {overview.user?.name || 'bạn'}, bắt đầu bài đầu tiên nhé!</h3>
          <p>Kết quả và thời gian luyện tập sẽ tự động xuất hiện tại đây sau khi bạn hoàn thành bài thi.</p>
          <Link to="/de-thi/ielts" className="learning-start-link">Khám phá kho đề <span>→</span></Link>
        </div>
      );
    }

    return (
      <>
        <div className="learning-stats">
          <div><span>Bài đã làm</span><strong>{overview.stats.total_tests}</strong></div>
          <div><span>Điểm TB</span><strong className="is-green">{overview.stats.average_score}</strong></div>
          <div><span>Giờ học</span><strong className="is-orange">{overview.stats.total_hours}h</strong></div>
        </div>
        {overview.draft && (
          <div className="learning-draft">
            <span>ĐANG LUYỆN TẬP</span><h3>{overview.draft.title}</h3>
            <div className="learning-progress"><i style={{ width: overview.draft.total_questions ? `${Math.min(100, overview.draft.answered_questions / overview.draft.total_questions * 100)}%` : '25%' }} /></div>
            <small>Đã lưu {overview.draft.answered_questions} câu trả lời</small>
          </div>
        )}
        <div className="learning-recent">
          <span>Kết quả gần đây</span>
          {overview.recent_results.map(item => (
            <Link to={`/exam/result/${item.id}/review`} key={item.id} className="learning-result-row">
              <i style={{ background: `${skillColors[item.skill] || '#6920E0'}18`, color: skillColors[item.skill] || '#6920E0' }}>▤</i>
              <div><strong>{item.title}</strong><span><b style={{ width: `${Math.max(4, item.score / 9 * 100)}%`, background: skillColors[item.skill] || '#6920E0' }} /></span></div>
              <em style={{ color: skillColors[item.skill] || '#6920E0' }}>{item.score}</em>
            </Link>
          ))}
        </div>
      </>
    );
  };

  return (
    <section className="learning-experience">
      <div className="learning-experience__inner">
        <div className="learning-experience__copy">
          <span className="learning-kicker">TRẢI NGHIỆM HỌC TẬP</span>
          <h2>Học và luyện thi <b>mọi lúc mọi nơi</b></h2>
          <p>Truy cập NerdyBird trên máy tính hoặc thiết bị di động để luyện đề, theo dõi tiến độ học tập và nhận gợi ý cải thiện từ AI mọi lúc, mọi nơi.</p>
          <ul><li>Luyện đề IELTS, TOEIC trực tuyến</li><li>Theo dõi tiến độ và kết quả học tập</li><li>Nhận phản hồi và gợi ý cải thiện từ AI</li><li>Giao diện dễ dùng cho học viên và giáo viên</li></ul>
          <Link to="/de-thi/ielts" className="learning-main-cta">Bắt đầu luyện tập <span>→</span></Link>
        </div>
        <div className="learning-dashboard">
          <div className="learning-dashboard__badge">✦ AI Feedback</div>
          <div className="learning-dashboard__bar"><span /><span /><span /><i /></div>
          <div className="learning-dashboard__tabs"><b>IELTS</b><span>TOEIC</span></div>
          {renderPanelContent()}
        </div>
      </div>
    </section>
  );
}
