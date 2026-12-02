(function() {
    window.GitEmbedFeiCodeBlock = window.GitEmbedFeiCodeBlock || {};

    const getDisplayAvatarUrl = (repoData) => {
        if (repoData.repo_avatar_url) {
            return repoData.repo_avatar_url;
        }
        if (repoData.owner && repoData.owner.avatar_url) {
            return repoData.owner.avatar_url;
        }
        return '';
    };

    const handleDownload = (url, filename) => {
        window.open(url, '_blank');
    };

    const renderPreview = ({ el, Spinner, Notice, __, loading, error, repoData, attributes }) => {
        const {
            showDescription, showStats, showLanguage,
            showActions, showViewButton, showCloneButton, showDownloadButton, showIssuesButton, showForksButton,
            showAvatar, showSiteInfo, avatarSize, cardStyle, buttonStyle, buttonSize
        } = attributes;

        if (loading) {
            return el('div', { className: 'git-embed-loading' },
                el(Spinner),
                el('p', null, __('Fetching repository data...', 'git-embed-feicode'))
            );
        }

        if (error) {
            return el(Notice, {
                status: 'error',
                isDismissible: false
            }, error);
        }

        if (!repoData) {
            return el('div', { className: 'git-embed-placeholder' },
                el('div', { className: 'git-embed-placeholder-content' },
                    el('span', { className: 'dashicons dashicons-embed-generic git-embed-placeholder-icon' }),
                    el('h3', null, __('Git Repository Embed', 'git-embed-feicode')),
                    el('p', null, __('Configure your repository details in the sidebar', 'git-embed-feicode'))
                )
            );
        }

        const cardClass = `git-embed-card${cardStyle !== 'default' ? ` git-embed-card-${cardStyle}` : ''}`;
        const avatarClass = `git-embed-avatar git-embed-avatar-${avatarSize}`;
        const buttonClass = `git-embed-button-${buttonSize}`;

        const downloadInfo = repoData.download_info || {};
        const downloadUrl = downloadInfo.url || repoData.archive_url || '';
        const downloadFilename = downloadInfo.filename || `${repoData.name}.zip`;
        const downloadTitle = downloadInfo.name ?
            __('Download', 'git-embed-feicode') + ' ' + downloadInfo.name + ' (' + downloadInfo.version + ')' :
            __('Download ZIP', 'git-embed-feicode');

        const displayAvatarUrl = getDisplayAvatarUrl(repoData);

        return el('div', { className: cardClass },
            showSiteInfo && repoData.site_info && el('div', {
                className: `git-embed-site-info platform-${repoData.platform || 'github'}`
            },
                el('img', {
                    src: repoData.site_info.favicon,
                    alt: repoData.site_info.name,
                    className: 'git-embed-site-favicon',
                    onError: (e) => e.target.style.display = 'none'
                }),
                el('span', { className: 'git-embed-site-name' },
                    el('a', {
                        href: repoData.site_info.url,
                        target: '_blank',
                        rel: 'noopener'
                    }, repoData.site_info.name)
                )
            ),

            el('div', { className: 'git-embed-header' },
                el('div', { className: 'git-embed-title-section' },
                    showAvatar && displayAvatarUrl && el('img', {
                        src: displayAvatarUrl,
                        alt: repoData.name,
                        className: avatarClass,
                        title: repoData.repo_avatar_url ? __('Repository Avatar', 'git-embed-feicode') : __('Owner Avatar', 'git-embed-feicode')
                    }),
                    el('div', { className: 'git-embed-title-content' },
                        el('h3', { className: 'git-embed-title' },
                            el('span', { className: 'dashicons dashicons-embed-generic git-embed-repo-icon' }),
                            el('a', {
                                href: repoData.html_url,
                                target: '_blank',
                                rel: 'noopener'
                            }, repoData.full_name)
                        ),
                        showAvatar && repoData.owner && el('div', { className: 'git-embed-owner-info' },
                            repoData.owner.type && el('span', { className: 'git-embed-owner-type' }, repoData.owner.type),
                            el('a', {
                                href: repoData.owner.html_url,
                                target: '_blank',
                                rel: 'noopener',
                                className: 'git-embed-owner-link'
                            }, `@${repoData.owner.login}`),
                            repoData.repo_avatar_url && el('span', {
                                className: 'git-embed-repo-avatar-badge',
                                title: __('Repository has custom avatar', 'git-embed-feicode')
                            },
                                el('span', { className: '' })
                            )
                        )
                    )
                ),
                el('div', { className: 'git-embed-meta-section' },
                    showLanguage && repoData.language && el('span', { className: 'git-embed-language' },
                        el('span', { className: 'dashicons dashicons-editor-code' }),
                        repoData.language
                    ),
                    el('span', {
                        className: `git-embed-platform-badge platform-${repoData.platform || 'github'}`
                    }, repoData.platform ? repoData.platform.toUpperCase() : 'GITHUB')
                )
            ),

            showDescription && repoData.description &&
                el('p', { className: 'git-embed-description' },
                    el('span', { className: 'dashicons dashicons-editor-quote' }),
                    repoData.description
                ),
            showStats && el('div', { className: 'git-embed-stats' },
                el('span', { className: 'git-embed-stat' },
                    el('span', { className: 'dashicons dashicons-star-filled' }),
                    el('span', { className: 'git-embed-stat-label' }, __('Stars:', 'git-embed-feicode')),
                    el('span', { className: 'git-embed-stat-value' }, repoData.stargazers_count.toLocaleString())
                ),
                el('span', { className: 'git-embed-stat' },
                    el('span', { className: 'dashicons dashicons-networking' }),
                    el('span', { className: 'git-embed-stat-label' }, __('Forks:', 'git-embed-feicode')),
                    el('span', { className: 'git-embed-stat-value' }, repoData.forks_count.toLocaleString())
                ),
                el('span', { className: 'git-embed-stat' },
                    el('span', { className: 'dashicons dashicons-editor-help' }),
                    el('span', { className: 'git-embed-stat-label' }, __('Issues:', 'git-embed-feicode')),
                    el('span', { className: 'git-embed-stat-value' }, repoData.open_issues_count.toLocaleString())
                )
            ),
            showActions && (showViewButton || showCloneButton || showDownloadButton || showIssuesButton || showForksButton) &&
                el('div', { className: 'git-embed-actions' },
                    showViewButton && el('a', {
                        href: repoData.html_url,
                        className: `git-embed-button git-embed-button-${buttonStyle} ${buttonClass}`,
                        target: '_blank',
                        rel: 'noopener'
                    },
                        el('span', { className: 'dashicons dashicons-external' }),
                        __('View Repository', 'git-embed-feicode')
                    ),
                    showCloneButton && el('span', {
                        className: `git-embed-button git-embed-button-secondary ${buttonClass}`,
                        title: __('Clone URL:', 'git-embed-feicode') + ' ' + repoData.clone_url
                    },
                        el('span', { className: 'dashicons dashicons-admin-page' }),
                        __('Clone', 'git-embed-feicode')
                    ),
                    showDownloadButton && downloadUrl && el('button', {
                        className: `git-embed-button git-embed-button-secondary ${buttonClass}`,
                        onClick: () => handleDownload(downloadUrl, downloadFilename),
                        title: downloadTitle
                    },
                        el('span', { className: 'dashicons dashicons-download' }),
                        downloadInfo.type === 'release' && downloadInfo.version ?
                            __('Download', 'git-embed-feicode') + ' ' + downloadInfo.version :
                            __('Download ZIP', 'git-embed-feicode')
                    ),
                    showIssuesButton && el('a', {
                        href: `${repoData.html_url}/issues`,
                        className: `git-embed-button git-embed-button-outline ${buttonClass}`,
                        target: '_blank',
                        rel: 'noopener'
                    },
                        el('span', { className: 'dashicons dashicons-editor-help' }),
                        __('Issues', 'git-embed-feicode') + ' (' + repoData.open_issues_count.toLocaleString() + ')'
                    ),
                    showForksButton && el('a', {
                        href: `${repoData.html_url}/forks`,
                        className: `git-embed-button git-embed-button-outline ${buttonClass}`,
                        target: '_blank',
                        rel: 'noopener'
                    },
                        el('span', { className: 'dashicons dashicons-networking' }),
                        __('Forks', 'git-embed-feicode') + ' (' + repoData.forks_count.toLocaleString() + ')'
                    )
                )
        );
    };

    window.GitEmbedFeiCodeBlock.getDisplayAvatarUrl = getDisplayAvatarUrl;
    window.GitEmbedFeiCodeBlock.handleDownload = handleDownload;
    window.GitEmbedFeiCodeBlock.renderPreview = renderPreview;
})();
