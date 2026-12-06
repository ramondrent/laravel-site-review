import '../css/site-review.css';
import { initFeedback } from './feedback';
import { initTextReview } from './text-review';
import { initReviewAccess } from './review-access';
import { initReviewCursors } from './review-cursors';
import { initReviewCanvas } from './review-canvas';
import { initUndoShortcuts } from './review-ui';

if (!window.__siteReviewInitialized) {
  window.__siteReviewInitialized = true;
  initUndoShortcuts();
  initFeedback();
  initTextReview();
  initReviewAccess();
  initReviewCursors();
  initReviewCanvas();
}
