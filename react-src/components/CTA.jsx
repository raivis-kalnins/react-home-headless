import { createElement } from '@wordpress/element';

export default function CTA({ cta }) {
  return createElement(
    'section',
    { className: 'rhhv-cta' },
    createElement('h2', null, cta.title || ''),
    createElement('p', null, cta.text || ''),
    cta.buttonText
      ? createElement('a', { href: cta.buttonUrl || '#', className: 'rhhv-btn' }, cta.buttonText)
      : null
  );
}
