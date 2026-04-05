import { createElement, Fragment } from '@wordpress/element';
import App from './App.jsx';

const root = document.getElementById('rhhv-root');

if (root) {
  const app = wp.element.createRoot ? wp.element.createRoot(root) : null;
  if (app) {
    app.render(createElement(App, { data: window.rhhvData || {} }));
  } else {
    // fallback for older environments
    wp.element.render(createElement(App, { data: window.rhhvData || {} }), root);
  }
}
