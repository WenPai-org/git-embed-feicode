(function() {
    const { registerBlockType } = wp.blocks;
    const { createElement: el, useState, useEffect } = wp.element;
    const {
        InspectorControls,
        BlockControls,
        BlockAlignmentToolbar,
        useBlockProps
    } = wp.blockEditor;
    const {
        PanelBody,
        TextControl,
        ToggleControl,
        SelectControl,
        Button,
        Spinner,
        Notice
    } = wp.components;
    const { __ } = wp.i18n;
    const parts = window.GitEmbedFeiCodeBlock || {};

    registerBlockType('git-embed-feicode/repository', {
        title: __('Git Repository', 'git-embed-feicode'),
        description: __('Embed a Git repository with information and stats', 'git-embed-feicode'),
        icon: 'embed-generic',
        category: 'embed',
        supports: {
            align: ['left', 'center', 'right', 'wide', 'full']
        },
        attributes: parts.BLOCK_ATTRIBUTES,

        edit: function(props) {
            const { attributes, setAttributes } = props;
            const { platform, customDomain, customSiteName, owner, repo, alignment } = attributes;

            const [repoData, setRepoData] = useState(null);
            const [loading, setLoading] = useState(false);
            const [error, setError] = useState('');

            const blockProps = useBlockProps({
                className: alignment !== 'none' ? `align${alignment}` : ''
            });

            const fetchRepoData = () => {
                if (!owner || !repo) {
                    setError(__('Please enter repository owner and name', 'git-embed-feicode'));
                    return;
                }

                if ((platform === 'gitea' || platform === 'forgejo' || platform === 'gitlab' || platform === 'custom') && !customDomain) {
                    setError(__('Please enter custom domain for', 'git-embed-feicode') + ' ' + platform.charAt(0).toUpperCase() + platform.slice(1));
                    return;
                }

                setLoading(true);
                setError('');

                const formData = new FormData();
                formData.append('action', 'git_embed_fetch');
                formData.append('platform', platform);
                formData.append('customDomain', customDomain);
                formData.append('customSiteName', customSiteName);
                formData.append('owner', owner);
                formData.append('repo', repo);
                formData.append('nonce', gitEmbedAjax.nonce);

                fetch(gitEmbedAjax.url, {
                    method: 'POST',
                    body: formData
                })
                .then(response => response.json())
                .then(data => {
                    setLoading(false);
                    if (data.success) {
                        setRepoData(data.data);
                        setError('');
                    } else {
                        setError(data.data || __('Failed to fetch repository', 'git-embed-feicode'));
                        setRepoData(null);
                    }
                })
                .catch(err => {
                    setLoading(false);
                    setError(__('Network error occurred', 'git-embed-feicode'));
                    setRepoData(null);
                });
            };

            useEffect(() => {
                if (owner && repo && (platform === 'github' || (platform !== 'github' && customDomain))) {
                    fetchRepoData();
                }
            }, [owner, repo, platform, customDomain, customSiteName]);

            return el('div', blockProps,
                el(BlockControls, null,
                    el(BlockAlignmentToolbar, {
                        value: alignment,
                        onChange: (value) => setAttributes({ alignment: value })
                    })
                ),
                parts.renderInspector({
                    el, InspectorControls, PanelBody, TextControl, ToggleControl, SelectControl, Button, __,
                    attributes, setAttributes, loading, fetchRepoData
                }),
                el('div', { className: 'wp-block-git-embed-feicode-repository' },
                    parts.renderPreview({
                        el, Spinner, Notice, __, loading, error, repoData, attributes
                    })
                )
            );
        },

        save: function() {
            return null;
        }
    });
})();
