import React from 'react';
import { Link } from 'react-router-dom';
import LearningExperience from '../components/LearningExperience';
import hicon1 from '@/assets/images/hicon1.svg';
import hicon2 from '@/assets/images/hicon2.svg';
import hicon3 from '@/assets/images/hicon3.svg';
import hicon4 from '@/assets/images/hicon4.svg';
import './Home.css';

const features = [
  { icon: '▣', tag: '8.000+ ĐỀ THI', title: 'Kho đề & bài tập bổ sung thường xuyên', text: 'NerdyBird liên tục cập nhật đề luyện tập, bài tập kỹ năng và tài liệu học tập mới, giúp học viên luôn có nội dung phù hợp để rèn luyện.' },
  { icon: '✣', tag: 'AI-POWERED', title: 'Áp dụng AI vào học tập', text: 'AI hỗ trợ phân tích bài làm, gợi ý cải thiện, chấm điểm và cá nhân hóa lộ trình luyện tập theo năng lực của từng học viên.', featured: true },
  { icon: '▤', tag: 'IELTS & TOEIC', title: 'Đầy đủ bài tập cho IELTS & TOEIC', text: 'Cung cấp hệ thống bài tập và bộ luyện thi cho IELTS, TOEIC với đầy đủ Reading, Listening, Writing và Speaking.', orange: true },
];

const stories = [
  { initials: 'NM', name: 'Nguyễn Minh Anh', score: 'IELTS 7.5', quote: 'NerdyBird giúp mình luyện tập mỗi ngày rất tiện lợi. AI feedback cực kỳ hữu ích, mình tăng được 1 band chỉ sau 2 tháng!' },
  { initials: 'TH', name: 'Trần Hữu Khoa', score: 'TOEIC 905', quote: 'Kho đề rất phong phú, mình làm đủ các dạng bài. Giao diện đẹp, dễ dùng, tiến độ học tập được theo dõi rõ ràng.' },
  { initials: 'LP', name: 'Lê Phương Linh', score: 'IELTS 8.0', quote: 'Tính năng AI chấm Writing quá hay! Mình tiết kiệm được rất nhiều chi phí thuê gia sư mà kết quả vẫn rất tốt.' },
];

export default function Home() {
  return (
    <div className="home-page">
      <section className="hero-section">
        <div className="hero-inner">
          <div className="hero-content">
            <h1 className="hero-title">
              <span className="hero-brand">NerdyBird</span>
              <span className="hero-heading-line"><span className="hero-purple">– Nền tảng luyện đề</span><span className="hero-dark"> &amp; học tập </span><span className="hero-orange">thông minh</span></span>
            </h1>
            <p className="hero-desc">NerdyBird là nền tảng được phát triển nhằm giúp học viên trải nghiệm thi IELTS, TOEIC sát đề thi thật, với giao diện gần gũi kèm giải thích chi tiết.</p>
            <div className="hero-actions"><Link to="/register" className="hero-button hero-button-primary">Đăng ký miễn phí ngay <span>›</span></Link><Link to="/de-thi/ielts" className="hero-button hero-button-outline">Khám phá kho đề</Link></div>
          </div>
          {[hicon1, hicon2, hicon3, hicon4].map((icon, index) => <img key={icon} src={icon} alt="" className={`hicon${index + 1}`} aria-hidden="true" />)}
        </div>
      </section>

      <section className="section-two">
        <div className="section-two__inner">
          <div className="section-two__header"><span className="section-two__eyebrow">TÍNH NĂNG NỔI BẬT</span><h2>NerdyBird <span>có gì?</span></h2><p>Tất cả công cụ luyện tập cần thiết để học viên học tốt hơn và luyện thi hiệu quả hơn.</p></div>
          <div className="section-two__grid">
            {features.map((feature) => (
              <article key={feature.title} className={`feature-overview-card${feature.featured ? ' feature-overview-card--featured' : ''}`}>
                <div className="feature-overview-card__top"><span className={`feature-overview-card__icon${feature.featured ? ' feature-overview-card__icon--orange' : ''}`}>{feature.icon}</span><span className={`feature-overview-card__tag${feature.orange ? ' feature-overview-card__tag--orange' : ''}`}>{feature.tag}</span></div>
                <h3>{feature.title}</h3><p>{feature.text}</p><Link to="/de-thi/ielts" className="feature-overview-card__link">Tìm hiểu thêm <span>›</span></Link>
              </article>
            ))}
          </div>
        </div>
      </section>

      <LearningExperience />

      <section className="student-stories">
        <div className="student-stories__inner">
          <h2>Học viên nói gì về <span>NerdyBird?</span></h2>
          <div className="student-stories__grid">
            {stories.map((story) => (
              <article key={story.name} className="student-story-card">
                <div className="student-story-card__stars" aria-label="5 trên 5 sao">★★★★★</div><blockquote>“{story.quote}”</blockquote>
                <div className="student-story-card__author"><span>{story.initials}</span><div><strong>{story.name}</strong><small>{story.score}</small></div></div>
              </article>
            ))}
          </div>
        </div>
      </section>

      <section className="home-final-cta">
        <div className="home-final-cta__inner">
          <span className="home-final-cta__icon" aria-hidden="true">🦉</span>
          <h2>Sẵn sàng học tập cùng NerdyBird?</h2>
          <p>Tạo tài khoản miễn phí và bắt đầu luyện đề ngay hôm nay.</p>
          <div className="home-final-cta__actions"><Link to="/register" className="home-final-cta__primary">✓ Đăng ký miễn phí ngay</Link><Link to="/de-thi/ielts" className="home-final-cta__outline">Xem demo</Link></div>
          <div className="home-final-cta__benefits"><span>✓ Miễn phí mãi mãi</span><span>✓ Không cần thẻ tín dụng</span><span>✓ Cài đặt trong 60 giây</span></div>
        </div>
      </section>
    </div>
  );
}
