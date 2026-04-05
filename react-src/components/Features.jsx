import { createElement } from '@wordpress/element';

export default function Features({ features }) {
  return createElement(
    'section',
    { className: 'rhhv-features', id: 'features' },
    createElement('h2', null, 'Features'),
    createElement(
      'div',
      { className: 'rhhv-grid' },
      ...(features || []).map((item, index) =>
        createElement(
          'article',
          { className: 'rhhv-card', key: index },
          createElement('h3', null, item.title || ''),
          createElement('p', null, item.text || '')
        )
      )
    )
  );
}
