import { createElement, Fragment } from '@wordpress/element';
import Hero from './components/Hero.jsx';
import Features from './components/Features.jsx';
import CTA from './components/CTA.jsx';
import Testimonials from './components/Testimonials.jsx';

export default function App({ data }) {
  const settings = data?.settings || {};

  return createElement(
    'div',
    { className: 'rhhv-app' },
    createElement(Hero, { hero: settings.hero || {} }),
    createElement(Features, { features: settings.features || [] }),
    createElement(CTA, { cta: settings.cta || {} }),
    createElement(Testimonials, { testimonials: settings.testimonials || [] })
  );
}
