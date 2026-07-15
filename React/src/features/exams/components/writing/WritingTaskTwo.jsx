import WritingAnswerSections from './WritingAnswerSections';
import WritingTaskHeader from './WritingTaskHeader';
import { memo } from 'react';

const WritingTaskTwo = ({ group, answers, onAnswerChange }) => {
  return (
    <div
      id={`question-group-${group.id}`}
      className="writing-test__task writing-test__task--task-2"
    >
      <WritingTaskHeader group={group} />

      <div className="writing-test__task-left">
        <div className="writing-test__answer-header">
          You should spend about 40 minutes on this task.
        </div>

        {group.contentHtml && (
          <div
            className="writing-test__prompt-body writing-test__prompt-body--task-2"
            dangerouslySetInnerHTML={{ __html: group.contentHtml }}
          />
        )}
      </div>

      <WritingAnswerSections
        group={group}
        answers={answers}
        onAnswerChange={onAnswerChange}
      />
    </div>
  );
};

export default memo(WritingTaskTwo);
