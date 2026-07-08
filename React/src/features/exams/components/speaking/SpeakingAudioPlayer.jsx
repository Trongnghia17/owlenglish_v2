import { memo, useEffect, useRef, useState } from 'react';
import { formatSpeakingDuration } from '../../utils/speakingTest';
import { PauseIcon, PlayIcon } from './SpeakingIcons';

const SpeakingAudioPlayer = memo(function SpeakingAudioPlayer({ src }) {
  const audioRef = useRef(null);
  const [isPlaying, setIsPlaying] = useState(false);
  const [duration, setDuration] = useState(0);
  const [currentTime, setCurrentTime] = useState(0);

  useEffect(() => {
    setIsPlaying(false);
    setCurrentTime(0);
    setDuration(0);
  }, [src]);

  const progress = duration > 0 ? (currentTime / duration) * 100 : 0;

  const togglePlayback = () => {
    const audio = audioRef.current;
    if (!audio) return;

    if (audio.paused) {
      audio.play();
      return;
    }

    audio.pause();
  };

  const handleSeek = (event) => {
    const audio = audioRef.current;
    if (!audio || duration <= 0) return;

    const nextTime = (Number(event.target.value) / 100) * duration;
    audio.currentTime = nextTime;
    setCurrentTime(nextTime);
  };

  return (
    <div className="speaking-test__audio-player">
      <audio
        ref={audioRef}
        src={src}
        preload="metadata"
        onLoadedMetadata={(event) => setDuration(event.currentTarget.duration || 0)}
        onTimeUpdate={(event) => setCurrentTime(event.currentTarget.currentTime || 0)}
        onPlay={() => setIsPlaying(true)}
        onPause={() => setIsPlaying(false)}
        onEnded={() => setIsPlaying(false)}
      />
      <button
        type="button"
        className="speaking-test__audio-play"
        onClick={togglePlayback}
        aria-label={isPlaying ? 'Pause recording' : 'Play recording'}
      >
        {isPlaying ? <PauseIcon /> : <PlayIcon />}
      </button>
      <span className="speaking-test__audio-time">{formatSpeakingDuration(currentTime)}</span>
      <input
        type="range"
        min="0"
        max="100"
        value={progress}
        onChange={handleSeek}
        className="speaking-test__audio-range"
        style={{ '--progress': `${progress}%` }}
        aria-label="Recording progress"
      />
      <span className="speaking-test__audio-time">{formatSpeakingDuration(duration)}</span>
      <svg className="speaking-test__audio-volume" width="14" height="14" viewBox="0 0 16 16" fill="none" aria-hidden="true">
        <path d="M2 6v4h3l4 3V3L5 6H2Z" fill="currentColor" />
        <path d="M11 5.5a3.5 3.5 0 0 1 0 5M13 4a5.75 5.75 0 0 1 0 8" stroke="currentColor" strokeWidth="1.3" strokeLinecap="round" />
      </svg>
    </div>
  );
});

export default SpeakingAudioPlayer;

