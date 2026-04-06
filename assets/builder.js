/**
 * React Home Headless Builder JavaScript
 */
(function($) {
    'use strict';
    
    $(document).ready(function() {
        let layout = [];
        let selectedComponent = null;
        
        // Initialize sortable canvas
        initSortable();
        
        // Initialize draggable components
        initDraggable();
        
        // Button handlers
        $('#rhh-clear').on('click', clearCanvas);
        $('#rhh-save').on('click', showSaveModal);
        $('#rhh-preview').on('click', showPreview);
        $('#rhh-publish').on('click', publishToHomepage);
        $('#rhh-load-page').on('click', loadPageContent);
        
        // Template actions
        $(document).on('click', '.rhh-delete-template', deleteTemplate);
        $(document).on('click', '.rhh-activate-template', activateTemplate);
        
        // Load template from URL if present
        loadTemplateFromURL();
        
        function initSortable() {
            $('#rhh-canvas-area').sortable({
                placeholder: 'ui-sortable-placeholder',
                handle: '.rhh-component-header',
                axis: 'y',
                tolerance: 'pointer',
                update: function() {
                    updateLayoutOrder();
                }
            });
        }
        
        function initDraggable() {
            $('.rhh-component-item').draggable({
                helper: 'clone',
                connectToSortable: '#rhh-canvas-area',
                appendTo: 'body',
                zIndex: 10000,
                start: function(e, ui) {
                    $(ui.helper).css('width', $(this).outerWidth());
                },
                stop: function(e, ui) {
                    const type = $(this).data('type');
                    const $existing = $('#rhh-canvas-area').find('.rhh-component-item');
                    
                    if ($existing.length) {
                        const $component = createComponent(type);
                        $existing.replaceWith($component);
                        updateLayoutOrder();
                        selectComponent($component);
                    }
                }
            });
        }
        
        function createComponent(type, props) {
            const defaults = getDefaultProps(type);
            const mergedProps = $.extend({}, defaults, props || {});
            
            const $el = $('<div>', {
                class: 'rhh-canvas-component',
                'data-type': type,
                'data-props': JSON.stringify(mergedProps)
            });
            
            const icon = getIconForType(type);
            const label = getLabelForType(type);
            
            $el.html(`
                <div class="rhh-component-header">
                    <span class="rhh-component-title">
                        <span class="dashicons ${icon}"></span>
                        ${label}
                    </span>
                    <span class="rhh-component-tools">
                        <button class="button rhh-edit" title="Edit">Edit</button>
                        <button class="button rhh-clone" title="Duplicate">Duplicate</button>
                        <button class="button button-link-delete rhh-remove" title="Remove">×</button>
                    </span>
                </div>
                <div class="rhh-component-content">
                    ${getComponentPreview(type, mergedProps)}
                </div>
            `);
            
            // Events
            $el.find('.rhh-edit').on('click', function(e) {
                e.stopPropagation();
                selectComponent($el);
            });
            
            $el.find('.rhh-clone').on('click', function(e) {
                e.stopPropagation();
                const $clone = createComponent(type, mergedProps);
                $el.after($clone);
                updateLayoutOrder();
            });
            
            $el.find('.rhh-remove').on('click', function(e) {
                e.stopPropagation();
                if (confirm('Remove this component?')) {
                    $el.remove();
                    updateLayoutOrder();
                    clearProperties();
                }
            });
            
            $el.on('click', function(e) {
                if (!$(e.target).closest('.rhh-component-tools').length) {
                    selectComponent($el);
                }
            });
            
            return $el;
        }
        
        function getIconForType(type) {
            const icons = {
                'header': 'dashicons-welcome-write-blog',
                'hero': 'dashicons-format-image',
                'content': 'dashicons-media-document',
                'grid': 'dashicons-grid-view',
                'sidebar': 'dashicons-align-none',
                'footer': 'dashicons-arrow-down-alt',
                'html': 'dashicons-editor-code',
                'react': 'dashicons-media-code'
            };
            return icons[type] || 'dashicons-screenoptions';
        }
        
        function getLabelForType(type) {
            const labels = {
                'header': 'Header',
                'hero': 'Hero Section',
                'content': 'Content',
                'grid': 'Post Grid',
                'sidebar': 'Sidebar',
                'footer': 'Footer',
                'html': 'Custom HTML',
                'react': 'React Component'
            };
            return labels[type] || type;
        }
        
        function getDefaultProps(type) {
            const defaults = {
                'header': {
                    title: rhhData.siteUrl.replace(/^https?:\/\//, ''),
                    bg_color: '#f8f9fa',
                    show_nav: true
                },
                'hero': {
                    headline: 'Welcome to Our Site',
                    subheadline: 'Discover amazing content',
                    gradient_start: '#667eea',
                    gradient_end: '#764ba2',
                    cta_text: 'Get Started',
                    cta_color: '#ff6b6b'
                },
                'content': {
                    show_title: true,
                    show_date: true,
                    content_type: 'full'
                },
                'grid': {
                    columns: 3,
                    posts_per_page: 6,
                    show_thumbnail: true
                },
                'html': {
                    html: '<div class="custom">\n  <h3>Custom HTML</h3>\n  <p>Edit this content</p>\n</div>'
                },
                'react': {
                    component_name: 'MyComponent',
                    props_json: '{}'
                }
            };
            return defaults[type] || {};
        }
        
        function getComponentPreview(type, props) {
            switch(type) {
                case 'header':
                    return `<div style="background:${props.bg_color};padding:15px;text-align:center;">
                        <strong>${escapeHtml(props.title)}</strong>
                        ${props.show_nav ? '<br><small>Nav: Home | About | Contact</small>' : ''}
                    </div>`;
                    
                case 'hero':
                    return `<div style="background:linear-gradient(135deg,${props.gradient_start},${props.gradient_end});color:#fff;padding:40px;text-align:center;border-radius:4px;">
                        <h3>${escapeHtml(props.headline)}</h3>
                        <p>${escapeHtml(props.subheadline)}</p>
                        ${props.cta_text ? `<button style="background:${props.cta_color};color:#fff;padding:8px 16px;border:0;border-radius:4px;">${escapeHtml(props.cta_text)}</button>` : ''}
                    </div>`;
                    
                case 'content':
                    return `<div style="padding:20px;background:#f8f9fa;border-radius:4px;">
                        <em>📄 WordPress Content</em>
                        ${props.show_title ? '<h4>Page Title</h4>' : ''}
                        <p>Content will render here...</p>
                    </div>`;
                    
                case 'grid':
                    const cols = parseInt(props.columns) || 3;
                    let grid = `<div style="display:grid;grid-template-columns:repeat(${cols},1fr);gap:15px;">`;
                    for (let i = 0; i < cols; i++) {
                        grid += `<div style="background:#f0f0f1;padding:15px;border-radius:4px;">
                            <div style="height:80px;background:#ddd;margin-bottom:10px;border-radius:2px;"></div>
                            <strong>Post ${i+1}</strong>
                        </div>`;
                    }
                    grid += '</div>';
                    return grid;
                    
                case 'html':
                    return `<div style="background:#f0f0f1;padding:15px;border-radius:4px;font-family:monospace;font-size:11px;">
                        <pre style="margin:0;white-space:pre-wrap;">${escapeHtml(props.html.substring(0, 150))}${props.html.length > 150 ? '...' : ''}</pre>
                    </div>`;
                    
                case 'react':
                    return `<div style="background:#e8f4f8;padding:20px;border-left:4px solid #2271b1;border-radius:4px;">
                        <strong>&lt;${escapeHtml(props.component_name)} /&gt;</strong>
                        <br><small style="color:#666;">React Component</small>
                    </div>`;
                    
                default:
                    return `<p>Component: ${type}</p>`;
            }
        }
        
        function selectComponent($el) {
            $('.rhh-canvas-component').removeClass('selected');
            $el.addClass('selected');
            selectedComponent = $el;
            
            const type = $el.data('type');
            const props = JSON.parse($el.attr('data-props') || '{}');
            
            renderProperties(type, props);
        }
        
        function renderProperties(type, props) {
            const fields = getPropertyFields(type);
            let html = `<h4>${getLabelForType(type)} Settings</h4>`;
            
            fields.forEach(field => {
                const val = props[field.name] !== undefined ? props[field.name] : (field.default || '');
                
                html += `<div class="rhh-property-group">`;
                html += `<label>${field.label}</label>`;
                
                switch(field.type) {
                    case 'text':
                        html += `<input type="text" class="rhh-prop-field" data-prop="${field.name}" value="${escapeHtml(val)}">`;
                        break;
                    case 'textarea':
                        html += `<textarea class="rhh-prop-field" data-prop="${field.name}" rows="4">${escapeHtml(val)}</textarea>`;
                        break;
                    case 'color':
                        html += `<input type="color" class="rhh-prop-field" data-prop="${field.name}" value="${escapeHtml(val)}">`;
                        break;
                    case 'checkbox':
                        html += `<label><input type="checkbox" class="rhh-prop-field" data-prop="${field.name}" ${val ? 'checked' : ''}> Yes</label>`;
                        break;
                    case 'select':
                        html += `<select class="rhh-prop-field" data-prop="${field.name}">`;
                        field.options.forEach(opt => {
                            html += `<option value="${opt.value}" ${val == opt.value ? 'selected' : ''}>${opt.label}</option>`;
                        });
                        html += `</select>`;
                        break;
                    case 'number':
                        html += `<input type="number" class="rhh-prop-field" data-prop="${field.name}" value="${val}" min="${field.min||1}" max="${field.max||100}">`;
                        break;
                }
                
                html += `</div>`;
            });
            
            html += `<button class="button button-primary" id="rhh-apply-props" style="width:100%;">Apply Changes</button>`;
            
            $('#rhh-properties-content').html(html);
            
            $('#rhh-apply-props').on('click', function() {
                const newProps = {};
                
                $('.rhh-prop-field').each(function() {
                    const prop = $(this).data('prop');
                    const type = $(this).attr('type');
                    
                    if (type === 'checkbox') {
                        newProps[prop] = $(this).is(':checked');
                    } else {
                        newProps[prop] = $(this).val();
                    }
                });
                
                selectedComponent.attr('data-props', JSON.stringify(newProps));
                selectedComponent.find('.rhh-component-content').html(getComponentPreview(type, newProps));
                
                $(this).text('Saved!').delay(800).queue(function() {
                    $(this).text('Apply Changes').dequeue();
                });
                
                updateLayoutOrder();
            });
        }
        
        function getPropertyFields(type) {
            const fields = {
                'header': [
                    { name: 'title', label: 'Site Title', type: 'text', default: '' },
                    { name: 'bg_color', label: 'Background Color', type: 'color', default: '#f8f9fa' },
                    { name: 'show_nav', label: 'Show Navigation', type: 'checkbox', default: true }
                ],
                'hero': [
                    { name: 'headline', label: 'Headline', type: 'text', default: 'Welcome' },
                    { name: 'subheadline', label: 'Subheadline', type: 'text', default: '' },
                    { name: 'gradient_start', label: 'Gradient Start', type: 'color', default: '#667eea' },
                    { name: 'gradient_end', label: 'Gradient End', type: 'color', default: '#764ba2' },
                    { name: 'cta_text', label: 'Button Text', type: 'text', default: '' },
                    { name: 'cta_color', label: 'Button Color', type: 'color', default: '#ff6b6b' }
                ],
                'content': [
                    { name: 'show_title', label: 'Show Title', type: 'checkbox', default: true },
                    { name: 'show_date', label: 'Show Date', type: 'checkbox', default: true },
                    { name: 'content_type', label: 'Content Type', type: 'select', default: 'full', options: [
                        { value: 'full', label: 'Full Content' },
                        { value: 'excerpt', label: 'Excerpt Only' }
                    ]}
                ],
                'grid': [
                    { name: 'columns', label: 'Columns', type: 'number', default: 3, min: 1, max: 6 },
                    { name: 'posts_per_page', label: 'Posts Per Page', type: 'number', default: 6, min: 1, max: 24 },
                    { name: 'show_thumbnail', label: 'Show Thumbnails', type: 'checkbox', default: true }
                ],
                'html': [
                    { name: 'html', label: 'HTML Content', type: 'textarea', default: '' }
                ],
                'react': [
                    { name: 'component_name', label: 'Component Name', type: 'text', default: 'MyComponent' },
                    { name: 'props_json', label: 'Props (JSON)', type: 'textarea', default: '{}' }
                ]
            };
            
            return fields[type] || [];
        }
        
        function clearProperties() {
            $('#rhh-properties-content').html('<p class="rhh-no-selection">Select a component to edit properties</p>');
            selectedComponent = null;
        }
        
        function updateLayoutOrder() {
            layout = [];
            $('#rhh-canvas-area .rhh-canvas-component').each(function() {
                layout.push({
                    type: $(this).data('type'),
                    props: JSON.parse($(this).attr('data-props') || '{}')
                });
            });
            
            if (layout.length > 0) {
                $('.rhh-placeholder').remove();
            }
        }
        
        function clearCanvas() {
            if (!layout.length || confirm('Clear all components?')) {
                $('#rhh-canvas-area').html('<div class="rhh-placeholder">Drag components here or select a page</div>');
                layout = [];
                clearProperties();
            }
        }
        
        function showSaveModal() {
            if (!layout.length) {
                alert('Add components first!');
                return;
            }
            
            $('#rhh-modal-save').dialog({
                modal: true,
                width: 400,
                buttons: {
                    'Save': function() {
                        const name = $('#rhh-template-name').val().trim();
                        if (!name) {
                            alert('Enter template name');
                            return;
                        }
                        saveTemplate(name, false);
                        $(this).dialog('close');
                    },
                    'Cancel': function() {
                        $(this).dialog('close');
                    }
                }
            });
        }
        
        function saveTemplate(name, setActive) {
            const sourcePageId = $('#rhh-source').val();
            
            $.ajax({
                url: rhhData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'rhh_save_template',
                    nonce: rhhData.nonce,
                    name: name,
                    layout: JSON.stringify(layout),
                    source_page_id: sourcePageId,
                    set_active: setActive ? 1 : 0
                },
                success: function(res) {
                    if (res.success) {
                        alert('Template saved!');
                        if (setActive) {
                            window.location.reload();
                        }
                    } else {
                        alert('Error: ' + res.data);
                    }
                }
            });
        }
        
        function showPreview() {
            if (!layout.length) {
                alert('No components to preview');
                return;
            }
            
            const sourcePageId = $('#rhh-source').val();
            
            $.ajax({
                url: rhhData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'rhh_preview_template',
                    nonce: rhhData.nonce,
                    layout: JSON.stringify(layout),
                    source_page_id: sourcePageId
                },
                success: function(res) {
                    if (res.success) {
                        $('#rhh-preview-frame').attr('srcdoc', res.data.html);
                        $('#rhh-modal-preview').dialog({
                            modal: true,
                            width: 900,
                            height: 600
                        });
                    }
                }
            });
        }
        
        function publishToHomepage() {
            if (!layout.length) {
                alert('No layout to publish!');
                return;
            }
            
            if (!confirm('Publish this layout as active homepage?')) return;
            
            saveTemplate('Active Homepage', true);
        }
        
        function loadPageContent() {
            const pageId = $('#rhh-source').val();
            if (!pageId) {
                alert('Select a page first');
                return;
            }
            
            $.ajax({
                url: rhhData.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'rhh_get_page_blocks',
                    nonce: rhhData.nonce,
                    page_id: pageId
                },
                success: function(res) {
                    if (res.success) {
                        // Add content component
                        const $comp = createComponent('content', {
                            show_title: true,
                            show_date: true,
                            content_type: 'full'
                        });
                        $('#rhh-canvas-area').append($comp);
                        updateLayoutOrder();
                        
                        // Show page info
                        alert(`Loaded: ${res.data.title}\nBlocks: ${res.data.blocks.length}`);
                    }
                }
            });
        }
        
        function deleteTemplate() {
            const key = $(this).data('key');
            if (!confirm('Delete this template?')) return;
            
            // Would need additional AJAX handler for delete
            alert('Delete functionality would be implemented here');
        }
        
        function activateTemplate() {
            const key = $(this).data('key');
            // Would activate via AJAX
            alert('Activate: ' + key);
        }
        
        function loadTemplateFromURL() {
            const url = new URL(window.location.href);
            const template = url.searchParams.get('template');
            
            if (template) {
                $.ajax({
                    url: rhhData.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'rhh_load_template',
                        nonce: rhhData.nonce,
                        key: template
                    },
                    success: function(res) {
                        if (res.success && res.data.layout) {
                            $('#rhh-canvas-area').empty();
                            res.data.layout.forEach(function(comp) {
                                $('#rhh-canvas-area').append(createComponent(comp.type, comp.props));
                            });
                            updateLayoutOrder();
                            
                            if (res.data.source_page_id) {
                                $('#rhh-source').val(res.data.source_page_id);
                            }
                        }
                    }
                });
            }
        }
        
        // Utilities
        function escapeHtml(text) {
            const div = document.createElement('div');
            div.textContent = text;
            return div.innerHTML;
        }
    });
    
})(jQuery);