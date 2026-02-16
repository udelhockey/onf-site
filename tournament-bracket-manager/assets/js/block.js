/**
 * Tournament Bracket Manager – Gutenberg Block
 *
 * Registers a dynamic block that lets editors pick a tournament from a
 * dropdown. The bracket is rendered server-side via ServerSideRender.
 */
(function () {
    'use strict';

    var el              = wp.element.createElement;
    var registerBlock   = wp.blocks.registerBlockType;
    var InspectorControls = wp.blockEditor.InspectorControls;
    var ServerSideRender  = wp.serverSideRender || wp.components.ServerSideRender;
    var SelectControl   = wp.components.SelectControl;
    var Placeholder     = wp.components.Placeholder;
    var PanelBody       = wp.components.PanelBody;
    var Button          = wp.components.Button;
    var Fragment        = wp.element.Fragment;

    // Tournament data passed from PHP.
    var tournaments = (typeof tbmBlockData !== 'undefined' && tbmBlockData.tournaments)
        ? tbmBlockData.tournaments
        : [];

    // Build dropdown options.
    var selectOptions = [{ label: '— Select a tournament —', value: 0 }];
    tournaments.forEach(function (t) {
        selectOptions.push({
            label: t.title + ' — ' + t.status,
            value: t.id
        });
    });

    registerBlock('tbm/tournament-bracket', {
        title: 'Tournament Bracket',
        description: 'Display a tournament bracket.',
        category: 'widgets',
        icon: 'awards',
        supports: {
            html: false,
            multiple: true
        },
        attributes: {
            tournamentId: {
                type: 'number',
                default: 0
            }
        },

        edit: function (props) {
            var tournamentId = props.attributes.tournamentId;
            var setAttributes = props.setAttributes;

            function onChangeTournament(value) {
                setAttributes({ tournamentId: parseInt(value, 10) || 0 });
            }

            // No tournament selected — show placeholder.
            if (!tournamentId) {
                return el(Placeholder, {
                    icon: 'awards',
                    label: 'Tournament Bracket',
                    instructions: tournaments.length
                        ? 'Select a tournament to display its bracket.'
                        : 'No tournaments found. Create and start a tournament first.'
                },
                    tournaments.length
                        ? el(SelectControl, {
                            value: tournamentId,
                            options: selectOptions,
                            onChange: onChangeTournament
                        })
                        : null
                );
            }

            // Tournament selected — show preview + sidebar controls.
            var selectedTournament = null;
            tournaments.forEach(function (t) {
                if (t.id === tournamentId) selectedTournament = t;
            });

            return el(Fragment, null,
                // Sidebar inspector controls.
                el(InspectorControls, null,
                    el(PanelBody, { title: 'Tournament Settings', initialOpen: true },
                        selectedTournament
                            ? el('p', null,
                                el('strong', null, 'Current: '),
                                selectedTournament.title,
                                ' — ',
                                selectedTournament.status
                            )
                            : null,
                        el(SelectControl, {
                            label: 'Tournament',
                            value: tournamentId,
                            options: selectOptions,
                            onChange: onChangeTournament
                        }),
                        el(Button, {
                            variant: 'secondary',
                            isSmall: true,
                            onClick: function () {
                                setAttributes({ tournamentId: 0 });
                            },
                            style: { marginTop: '8px' }
                        }, 'Change Tournament')
                    )
                ),

                // Server-side rendered bracket preview.
                el('div', { className: 'tbm-block-preview' },
                    el(ServerSideRender, {
                        block: 'tbm/tournament-bracket',
                        attributes: props.attributes
                    })
                )
            );
        },

        save: function () {
            // Dynamic block — rendered on the server.
            return null;
        }
    });
})();
