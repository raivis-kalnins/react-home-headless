import { createElement } from '@wordpress/element';

export default function Hero({ hero }) {
  return createElement(
    'section',
    { className: 'rhhv-hero' },
    hero.eyebrow ? createElement('p', { className: 'rhhv-eyebrow' }, hero.eyebrow) : null,
    createElement('h1', null, hero.title || 'Headless Home'),
    createElement('p', null, hero.text || ''),
    hero.buttonText
      ? createElement('a', { href: hero.buttonUrl || '#', className: 'rhhv-btn' }, hero.buttonText)
      : null
  );
}
