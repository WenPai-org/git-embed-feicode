(function() {
    window.GitEmbedFeiCodeBlock = window.GitEmbedFeiCodeBlock || {};

    const BLOCK_ATTRIBUTES = {
        platform: { type: 'string', default: 'github' },
        customDomain: { type: 'string', default: '' },
        customSiteName: { type: 'string', default: '' },
        owner: { type: 'string', default: '' },
        repo: { type: 'string', default: '' },
        showDescription: { type: 'boolean', default: true },
        showStats: { type: 'boolean', default: true },
        showLanguage: { type: 'boolean', default: true },
        showActions: { type: 'boolean', default: true },
        showViewButton: { type: 'boolean', default: true },
        showCloneButton: { type: 'boolean', default: true },
        showDownloadButton: { type: 'boolean', default: true },
        showAvatar: { type: 'boolean', default: true },
        showSiteInfo: { type: 'boolean', default: true },
        avatarSize: { type: 'string', default: 'medium' },
        cardStyle: { type: 'string', default: 'default' },
        buttonStyle: { type: 'string', default: 'default' },
        buttonSize: { type: 'string', default: 'medium' },
        showIssuesButton: { type: 'boolean', default: false },
        showForksButton: { type: 'boolean', default: false },
        alignment: { type: 'string', default: 'none' }
    };

    const renderInspector = ({
        el, InspectorControls, PanelBody, TextControl, ToggleControl, SelectControl, Button, __,
        attributes, setAttributes, loading, fetchRepoData
    }) => {
        const {
            platform, customDomain, customSiteName, owner, repo, showDescription, showStats, showLanguage,
            showActions, showViewButton, showCloneButton, showDownloadButton, showIssuesButton, showForksButton,
            showAvatar, showSiteInfo, avatarSize, cardStyle, buttonStyle, buttonSize
        } = attributes;

        return el(InspectorControls, null,
            el(PanelBody, {
                title: __('Repository Settings', 'git-embed-feicode'),
                initialOpen: true
            },
                el(SelectControl, {
                    label: __('Platform', 'git-embed-feicode'),
                    value: platform,
                    options: [
                        { label: __('GitHub', 'git-embed-feicode'), value: 'github' },
                        { label: __('Gitea', 'git-embed-feicode'), value: 'gitea' },
                        { label: __('Forgejo', 'git-embed-feicode'), value: 'forgejo' },
                        { label: __('GitLab (Self-hosted)', 'git-embed-feicode'), value: 'gitlab' },
                        { label: __('Custom Git Service', 'git-embed-feicode'), value: 'custom' }
                    ],
                    onChange: (value) => setAttributes({ platform: value }),
                    help: platform !== 'github' ? __('Self-hosted Git service requires custom domain', 'git-embed-feicode') : '',
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                }),
                (platform !== 'github') && el(TextControl, {
                    label: __('Custom Domain', 'git-embed-feicode'),
                    value: customDomain,
                    onChange: (value) => setAttributes({ customDomain: value }),
                    placeholder: __('e.g. git.example.com', 'git-embed-feicode'),
                    help: __('Enter the domain of your', 'git-embed-feicode') + ' ' + platform.charAt(0).toUpperCase() + platform.slice(1) + ' ' + __('instance', 'git-embed-feicode'),
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                }),
                (platform !== 'github') && el(TextControl, {
                    label: __('Custom Site Name (Optional)', 'git-embed-feicode'),
                    value: customSiteName,
                    onChange: (value) => setAttributes({ customSiteName: value }),
                    placeholder: __('e.g. Company Git', 'git-embed-feicode'),
                    help: __('Override the automatically detected site name', 'git-embed-feicode'),
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                }),
                el(TextControl, {
                    label: __('Repository Owner', 'git-embed-feicode'),
                    value: owner,
                    onChange: (value) => setAttributes({ owner: value }),
                    placeholder: __('e.g. facebook', 'git-embed-feicode'),
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                }),
                el(TextControl, {
                    label: __('Repository Name', 'git-embed-feicode'),
                    value: repo,
                    onChange: (value) => setAttributes({ repo: value }),
                    placeholder: __('e.g. react', 'git-embed-feicode'),
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                }),
                el(Button, {
                    isPrimary: true,
                    onClick: fetchRepoData,
                    disabled: loading || !owner || !repo ||
                        (platform !== 'github' && !customDomain)
                }, loading ? __('Fetching...', 'git-embed-feicode') : __('Fetch Repository', 'git-embed-feicode'))
            ),
            el(PanelBody, {
                title: __('Display Options', 'git-embed-feicode'),
                initialOpen: false
            },
                el(ToggleControl, {
                    label: __('Show Site Information', 'git-embed-feicode'),
                    checked: showSiteInfo,
                    onChange: (value) => setAttributes({ showSiteInfo: value })
                }),
                el(ToggleControl, {
                    label: __('Show Avatar', 'git-embed-feicode'),
                    checked: showAvatar,
                    onChange: (value) => setAttributes({ showAvatar: value }),
                    help: __('Shows repository avatar if available, otherwise owner avatar', 'git-embed-feicode')
                }),
                showAvatar && el(SelectControl, {
                    label: __('Avatar Size', 'git-embed-feicode'),
                    value: avatarSize,
                    options: [
                        { label: __('Small', 'git-embed-feicode'), value: 'small' },
                        { label: __('Medium', 'git-embed-feicode'), value: 'medium' },
                        { label: __('Large', 'git-embed-feicode'), value: 'large' }
                    ],
                    onChange: (value) => setAttributes({ avatarSize: value }),
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                }),
                el(ToggleControl, {
                    label: __('Show Description', 'git-embed-feicode'),
                    checked: showDescription,
                    onChange: (value) => setAttributes({ showDescription: value })
                }),
                el(ToggleControl, {
                    label: __('Show Programming Language', 'git-embed-feicode'),
                    checked: showLanguage,
                    onChange: (value) => setAttributes({ showLanguage: value })
                }),
                el(ToggleControl, {
                    label: __('Show Statistics', 'git-embed-feicode'),
                    checked: showStats,
                    onChange: (value) => setAttributes({ showStats: value })
                }),
                el(ToggleControl, {
                    label: __('Show Action Buttons', 'git-embed-feicode'),
                    checked: showActions,
                    onChange: (value) => setAttributes({ showActions: value })
                })
            ),
            el(PanelBody, {
                title: __('Button Options', 'git-embed-feicode'),
                initialOpen: false
            },
                el(ToggleControl, {
                    label: __('Show View Repository Button', 'git-embed-feicode'),
                    checked: showViewButton,
                    onChange: (value) => setAttributes({ showViewButton: value }),
                    disabled: !showActions
                }),
                el(ToggleControl, {
                    label: __('Show Clone Button', 'git-embed-feicode'),
                    checked: showCloneButton,
                    onChange: (value) => setAttributes({ showCloneButton: value }),
                    disabled: !showActions
                }),
                el(ToggleControl, {
                    label: __('Show Download ZIP Button', 'git-embed-feicode'),
                    checked: showDownloadButton,
                    onChange: (value) => setAttributes({ showDownloadButton: value }),
                    disabled: !showActions
                }),
                el(ToggleControl, {
                    label: __('Show Issues Button', 'git-embed-feicode'),
                    checked: showIssuesButton,
                    onChange: (value) => setAttributes({ showIssuesButton: value }),
                    disabled: !showActions
                }),
                el(ToggleControl, {
                    label: __('Show Forks Button', 'git-embed-feicode'),
                    checked: showForksButton,
                    onChange: (value) => setAttributes({ showForksButton: value }),
                    disabled: !showActions
                }),
                el(SelectControl, {
                    label: __('Button Style', 'git-embed-feicode'),
                    value: buttonStyle,
                    options: [
                        { label: __('Default', 'git-embed-feicode'), value: 'default' },
                        { label: __('Primary (Green)', 'git-embed-feicode'), value: 'primary' },
                        { label: __('Secondary (Gray)', 'git-embed-feicode'), value: 'secondary' },
                        { label: __('Outline', 'git-embed-feicode'), value: 'outline' },
                        { label: __('Ghost', 'git-embed-feicode'), value: 'ghost' }
                    ],
                    onChange: (value) => setAttributes({ buttonStyle: value }),
                    disabled: !showActions,
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                }),
                el(SelectControl, {
                    label: __('Button Size', 'git-embed-feicode'),
                    value: buttonSize,
                    options: [
                        { label: __('Small', 'git-embed-feicode'), value: 'small' },
                        { label: __('Medium', 'git-embed-feicode'), value: 'medium' },
                        { label: __('Large', 'git-embed-feicode'), value: 'large' }
                    ],
                    onChange: (value) => setAttributes({ buttonSize: value }),
                    disabled: !showActions,
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                })
            ),
            el(PanelBody, {
                title: __('Style Options', 'git-embed-feicode'),
                initialOpen: false
            },
                el(SelectControl, {
                    label: __('Card Style', 'git-embed-feicode'),
                    value: cardStyle,
                    options: [
                        { label: __('Default', 'git-embed-feicode'), value: 'default' },
                        { label: __('Minimal', 'git-embed-feicode'), value: 'minimal' },
                        { label: __('Bordered', 'git-embed-feicode'), value: 'bordered' },
                        { label: __('Shadow', 'git-embed-feicode'), value: 'shadow' },
                        { label: __('Gradient', 'git-embed-feicode'), value: 'gradient' },
                        { label: __('Glassmorphism', 'git-embed-feicode'), value: 'glass' }
                    ],
                    onChange: (value) => setAttributes({ cardStyle: value }),
                    __next40pxDefaultSize: true,
                    __nextHasNoMarginBottom: true
                })
            )
        );
    };

    window.GitEmbedFeiCodeBlock.BLOCK_ATTRIBUTES = BLOCK_ATTRIBUTES;
    window.GitEmbedFeiCodeBlock.renderInspector = renderInspector;
})();
