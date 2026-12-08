( function ( wp, config ) {
	if ( ! wp || ! config ) {
		return;
	}

	const { createElement: el } = wp.element;
	const { Button } = wp.components;
	const { useSelect } = wp.data;
	const { __ } = wp.i18n;
	const PluginPostStatusInfo =
		( wp.editor && wp.editor.PluginPostStatusInfo ) ||
		( wp.editPost && wp.editPost.PluginPostStatusInfo );

	if ( ! PluginPostStatusInfo ) {
		return;
	}

	const confirmUnsaved = ( isDirty ) =>
		! isDirty ||
		// eslint-disable-next-line no-alert
		window.confirm(
			__(
				'This post has unsaved changes. The copy will use the last saved version. Continue?',
				'twinpost'
			)
		);

	const submitCopy = () => {
		const form = document.createElement( 'form' );
		form.method = 'post';
		form.action = config.adminPost;
		Object.entries( {
			action: 'twinpost_copy',
			post: String( config.postId ),
			_wpnonce: config.nonce,
		} ).forEach( ( [ name, value ] ) => {
			const input = document.createElement( 'input' );
			input.type = 'hidden';
			input.name = name;
			input.value = value;
			form.append( input );
		} );
		document.body.append( form );
		form.submit();
	};

	const DuplicatePanel = () => {
		const isDirty = useSelect(
			( select ) => select( 'core/editor' ).isEditedPostDirty(),
			[]
		);

		return el(
			PluginPostStatusInfo,
			{ className: 'twinpost-editor-panel' },
			el(
				'div',
				{ style: { display: 'flex', gap: '8px', flexWrap: 'wrap', width: '100%' } },
				el(
					Button,
					{
						variant: 'secondary',
						icon: 'admin-page',
						onClick: () => confirmUnsaved( isDirty ) && submitCopy(),
					},
					__( 'Duplicate', 'twinpost' )
				),
				el(
					Button,
					{
						variant: 'tertiary',
						href: config.optionsUrl,
						onClick: ( event ) => {
							if ( ! confirmUnsaved( isDirty ) ) {
								event.preventDefault();
							}
						},
					},
					__( 'With options…', 'twinpost' )
				)
			)
		);
	};

	wp.plugins.registerPlugin( 'twinpost', { render: DuplicatePanel } );
} )( window.wp, window.twinpostEditor );
