import { createElement } from '@wordpress/element';

export default function Testimonials({ testimonials }) {
  return createElement(
    'section',
    { className: 'rhhv-testimonials' },
    createElement('h2', null, 'Testimonials'),
    createElement(
      'div',
      { className: 'rhhv-grid' },
      ...(testimonials || []).map((item, index) =>
        createElement(
          'blockquote',
          { className: 'rhhv-card', key: index },
          createElement('p', null, item.quote || ''),
          createElement('footer', null, (item.name || '') + (item.role ? ' — ' + item.role : ''))
        )
      )
    )
  );
}
