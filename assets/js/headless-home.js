(function(){
  'use strict';
  var config = window.rhhHome || {};
  var rootId = config.rootId || 'rhh-react-root';
  var rootEl = document.getElementById(rootId);
  if (!rootEl || !window.React || !window.ReactDOM) return;
  var e = React.createElement;
  var restBase = rootEl.getAttribute('data-rest') || config.restBase || '/wp-json/rhh/v1';

  function preload(){
    if (window.__RHH_DATA__) return window.__RHH_DATA__;
    var node = document.getElementById('rhh-preload');
    if (!node) return null;
    try { return JSON.parse(node.textContent || '{}'); } catch(err) { return null; }
  }

  function api(path){
    return fetch(restBase.replace(/\/$/, '') + path, {credentials:'same-origin'}).then(function(r){ return r.json(); });
  }

  function useHomepage(){
    var initial = preload() || {};
    var pair = React.useState({data: initial, loading: !initial.id, error: null});
    var state = pair[0];
    var setState = pair[1];
    React.useEffect(function(){
      api('/homepage').then(function(data){ setState({data:data || initial, loading:false, error:null}); }).catch(function(error){ setState({data:initial, loading:false, error:error}); });
    }, []);
    return state;
  }

  function Header(props){
    var data = props.data || {};
    var nav = ((data.navigation || {}).items || []);
    var site = (((data.settings || {}).site) || {});
    return e('header', {className:'rhh-header'},
      e('a', {className:'rhh-brand', href:'/'}, site.name || data.title || 'Home'),
      nav.length ? e('nav', {className:'rhh-nav', 'aria-label':'Main navigation'}, nav.filter(function(item){return !item.parent;}).map(function(item){ return e('a', {key:item.id || item.url, href:item.url}, item.title); })) : null
    );
  }

  function RenderedBlock(props){
    var block = props.block || {};
    var className = 'rhh-block rhh-block-' + String(block.name || 'unknown').replace(/[^a-z0-9]+/gi, '-').toLowerCase();
    if (block.is_wpbb) className += ' rhh-wpbb-block';
    if (block.has_form) className += ' rhh-has-form';
    return e('section', {className:className, 'data-block':block.name, dangerouslySetInnerHTML:{__html:block.rendered || block.innerHTML || ''}});
  }

  function Blocks(props){
    var blocks = props.blocks || [];
    if (!blocks.length) return null;
    return e(React.Fragment, null, blocks.map(function(block){ return e(RenderedBlock, {block:block, key:block.id || Math.random()}); }));
  }

  function FormMount(props){
    var data = props.data || {};
    var initial = (((data.forms || {}).html) || '');
    var pair = React.useState(initial);
    var html = pair[0];
    var setHtml = pair[1];
    React.useEffect(function(){
      if (html) return;
      api('/form').then(function(form){ if (form && form.html) setHtml(form.html); }).catch(function(){});
    }, []);
    if (!html) return null;
    return e('section', {className:'rhh-form-section'}, e('div', {className:'rhh-form-shell', dangerouslySetInnerHTML:{__html:html}}));
  }

  function Footer(props){
    var data = props.data || {};
    var site = (((data.settings || {}).site) || {});
    return e('footer', {className:'rhh-footer'}, e('p', null, '\u00a9 ' + new Date().getFullYear() + ' ' + (site.name || data.title || 'WordPress')));
  }

  function App(){
    var state = useHomepage();
    var data = state.data || {};
    var blocks = (((data.content || {}).blocks) || []);
    var rendered = ((data.content || {}).rendered) || '';
    React.useEffect(function(){
      if (data.seo && data.seo.title) document.title = data.seo.title;
    }, [data && data.id]);
    return e('div', {className:'rhh-app'},
      e(Header, {data:data}),
      e('main', {className:'rhh-main'},
        blocks.length ? e(Blocks, {blocks:blocks}) : e('div', {className:'rhh-rendered-content', dangerouslySetInnerHTML:{__html:rendered}}),
        e(FormMount, {data:data})
      ),
      state.error ? e('div', {className:'rhh-error'}, 'Homepage API could not be refreshed. Showing preloaded content.') : null,
      e(Footer, {data:data})
    );
  }

  var root = ReactDOM.createRoot ? ReactDOM.createRoot(rootEl) : null;
  if (root) root.render(e(App)); else ReactDOM.render(e(App), rootEl);
})();
