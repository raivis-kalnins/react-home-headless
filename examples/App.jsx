import React, {useEffect, useState} from 'react';

const API_BASE = import.meta.env.VITE_WP_API_BASE || 'https://example.com/wp-json/rhh/v1';

function RenderedBlock({block}) {
  return (
    <section
      className={`block block-${block.name.replace(/[^a-z0-9]+/gi, '-').toLowerCase()} ${block.is_wpbb ? 'wpbb-block' : ''}`}
      data-component={block.component}
      dangerouslySetInnerHTML={{__html: block.rendered || block.innerHTML || ''}}
    />
  );
}

export default function App() {
  const [home, setHome] = useState(null);
  const [error, setError] = useState(null);

  useEffect(() => {
    fetch(`${API_BASE}/homepage`)
      .then((response) => response.json())
      .then(setHome)
      .catch(setError);
  }, []);

  if (error) return <main>Could not load WordPress headless homepage.</main>;
  if (!home) return <main>Loading...</main>;

  const nav = home.navigation?.items || [];
  const blocks = home.content?.blocks || [];

  return (
    <>
      <header>
        <a href="/">{home.settings?.site?.name || home.title}</a>
        <nav>{nav.filter((item) => !item.parent).map((item) => <a key={item.id} href={item.url}>{item.title}</a>)}</nav>
      </header>
      <main>
        {blocks.map((block) => <RenderedBlock key={block.id} block={block} />)}
      </main>
    </>
  );
}
