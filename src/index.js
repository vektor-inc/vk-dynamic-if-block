import { __, _x } from '@wordpress/i18n';
import { registerBlockType } from '@wordpress/blocks';
import {
	useBlockProps,
	InnerBlocks,
	InspectorControls,
} from '@wordpress/block-editor';
import { useEffect, useMemo, useState } from '@wordpress/element';
import {
	PanelBody,
	SelectControl,
	TextControl,
	ToggleControl,
	CheckboxControl,
	BaseControl,
	Button,
} from '@wordpress/components';
import { ReactComponent as Icon } from './icon.svg';
import transforms from './transforms';
import {
	CONDITION_TYPE_LABELS,
	PAGE_TYPE_DEFINITIONS,
	CUSTOM_FIELD_RULES,
	PERIOD_SETTINGS,
	PERIOD_METHODS,
	PAGE_HIERARCHY_OPTIONS,
	PAGE_SELECTION_SCOPE_OPTIONS,
	CONDITION_OPERATORS,
	BLOCK_CONFIG,
	createMigrationRules,
	buildMigrationValues,
	isOldAttributeSet,
	isOldAttributeCleared,
	insertMigratedConditions,
	OLD_ATTRIBUTE_CLEARED_VALUES,
	generateId,
	createConditionGroup,
	sortLanguages,
	MOBILE_DEVICE_OPTIONS,
	normalizeMobileDeviceValue,
	POST_FIELD_OPTIONS,
	getInnerBlocksLayout,
} from './constants';

// グローバル変数の宣言
/* global vkDynamicIfBlockLocalizeData */

/**
 * Whether the block editor reads the inner blocks template from the block type settings.
 * The value is judged in PHP and passed through wp_localize_script(), which turns a top-level
 * boolean into a string ("1" for true, "" for false). Only "1" (or a raw true) counts as supported.
 * Any other value, including a missing key, is treated as unsupported so that the child blocks
 * keep being placed in the legacy way.
 *
 * ブロックエディタが子ブロックの初期配置（template）をブロックの設定から読むかどうか。
 * PHP で判定して wp_localize_script() で渡しており、最上位の真偽値は文字列（true は "1"、false は ""）になる。
 * "1"（または変換されていない true）だけを対応とみなす。
 * キーが無い場合を含めそれ以外の値は未対応として扱い、今までの書き方で子ブロックを並べる。
 */
const isBlockTypeTemplateSupported = ( () => {
	if ( typeof vkDynamicIfBlockLocalizeData === 'undefined' ) {
		return false;
	}
	const value = vkDynamicIfBlockLocalizeData?.isBlockTypeTemplateSupported;
	return value === '1' || value === true;
} )();

/**
 * Block type settings that declare the inner blocks template.
 * Empty on older editors, which keep receiving the template through the InnerBlocks prop.
 *
 * 子ブロックの初期配置をブロックの設定で宣言する部分。
 * 対応していないエディタでは空にし、今までどおり InnerBlocks に渡す。
 */
const innerBlocksTemplateSettings = isBlockTypeTemplateSupported
	? { template: BLOCK_CONFIG.defaultTemplate }
	: {};

/**
 * Template passed to the InnerBlocks prop.
 * Keep it undefined (not null or []) on editors that read the block type settings, because any
 * other value counts as a template given by the caller: the deprecation warning stays and the
 * block type setting is not used.
 *
 * InnerBlocks に渡す初期配置。
 * ブロックの設定を読むエディタでは undefined にすること（null や [] にしない）。
 * それ以外の値は呼び出し側の指定として扱われ、非推奨の警告が残るうえ、ブロックの設定が使われないため。
 */
const innerBlocksTemplateProp = isBlockTypeTemplateSupported
	? undefined
	: BLOCK_CONFIG.defaultTemplate;

registerBlockType( 'vk-blocks/dynamic-if', {
	apiVersion: 3,
	title: __( 'Dynamic If', 'vk-dynamic-if-block' ),
	icon: <Icon />,
	transforms,
	category: 'theme',
	attributes: {
		conditions: {
			type: 'array',
			default: [
				{
					id: '',
					name: 'Condition 1',
					conditions: [],
					operator: 'and',
				},
			],
		},
		conditionOperator: {
			type: 'string',
			default: 'and',
		},
		exclusion: {
			type: 'boolean',
			default: false,
		},
		ifPageType: {
			type: 'string',
			default: 'none',
		},
		ifPostType: {
			type: 'string',
			default: 'none',
		},
		ifLanguage: {
			type: 'string',
			default: 'none',
		},
		userRole: {
			type: 'array',
			default: [],
		},
		postAuthor: {
			type: 'number',
			default: 0,
		},
		customFieldName: {
			type: 'string',
			default: '',
		},
		customFieldRule: {
			type: 'string',
			default: 'valueExists',
		},
		customFieldValue: {
			type: 'string',
			default: '',
		},
		periodDisplaySetting: {
			type: 'string',
			default: 'none',
		},
		periodSpecificationMethod: {
			type: 'string',
			default: 'direct',
		},
		periodDisplayValue: {
			type: 'string',
			default: '',
		},
		periodReferCustomField: {
			type: 'string',
			default: '',
		},
		showOnlyLoginUser: {
			type: 'boolean',
			default: false,
		},
		// Legacy attribute published in 1.3.0. It has to stay declared, because an
		// undeclared attribute is dropped when the block is parsed and would be lost
		// on the next save before it can be migrated into a condition.
		// 1.3.0 で公開された旧属性。宣言が無いとブロックのパース時に捨てられ、
		// 条件へ移行される前に次回保存で失われるため、互換用に宣言を残す
		showOnlyMobileDevice: {
			type: 'boolean',
			default: false,
		},
	},
	supports: {
		contentRole: true,
		html: false,
		innerBlocks: true,
	},
	...innerBlocksTemplateSettings,
	edit: function Edit( {
		attributes,
		setAttributes,
		__unstableParentLayout: parentLayout,
	} ) {
		const { conditions, conditionOperator, exclusion } = attributes;

		// 条件を更新する共通関数
		const updateConditionAt = ( groupIndex, conditionIndex, updater ) => {
			const newConditions = [ ...conditions ];
			newConditions[ groupIndex ] = {
				...newConditions[ groupIndex ],
				conditions: [ ...newConditions[ groupIndex ].conditions ],
			};

			const oldCondition =
				newConditions[ groupIndex ].conditions[ conditionIndex ];
			const updatedCondition = updater( oldCondition );
			newConditions[ groupIndex ].conditions[ conditionIndex ] =
				updatedCondition;
			setAttributes( { conditions: newConditions } );
		};

		// 空のIDを生成する（ブロック複製対策）
		useEffect( () => {
			if ( conditions && conditions.length > 0 ) {
				const hasEmptyIds = conditions.some(
					( group ) =>
						! group.id ||
						( group.conditions &&
							group.conditions.some(
								( condition ) => ! condition.id
							) )
				);

				if ( hasEmptyIds ) {
					const newConditions = conditions.map( ( group ) => ( {
						...group,
						id: group.id || generateId(),
						conditions: group.conditions
							? group.conditions.map( ( condition ) => ( {
									...condition,
									id: condition.id || generateId(),
							  } ) )
							: [],
					} ) );
					setAttributes( { conditions: newConditions } );
				}
			}
		}, [ conditions, setAttributes ] );

		// 既存ブロックから新形式への移行処理
		const [ hasMigrated, setHasMigrated ] = useState( false );
		const [ isMigrating, setIsMigrating ] = useState( false );

		useEffect( () => {
			// 既に移行済みの場合はスキップ
			if ( hasMigrated ) {
				return;
			}

			// 新しい形式が既に存在する場合は移行不要
			if (
				conditions &&
				conditions.length > 0 &&
				conditions[ 0 ] &&
				conditions[ 0 ].conditions &&
				Array.isArray( conditions[ 0 ].conditions ) &&
				conditions[ 0 ].conditions.length > 0
			) {
				setHasMigrated( true );
				return;
			}

			// 既存のconditionsが古い形式（直接条件オブジェクトの配列）の場合の処理
			if (
				conditions &&
				conditions.length > 0 &&
				conditions[ 0 ] &&
				conditions[ 0 ].type &&
				! conditions[ 0 ].conditions
			) {
				// 古い形式のconditionsを新しい形式に変換
				// 有効な条件のみを個別のグループとして作成
				const newConditions = conditions
					.filter( ( condition ) => {
						// 無効な条件をフィルタリング
						if ( ! condition || ! condition.type ) {
							return false;
						}

						// 各条件タイプに応じて有効性をチェック
						switch ( condition.type ) {
							case 'pageType':
								return (
									condition.values &&
									condition.values.ifPageType &&
									condition.values.ifPageType !== 'none'
								);
							case 'postType':
								return (
									condition.values &&
									condition.values.ifPostType &&
									condition.values.ifPostType !== 'none'
								);
							case 'language':
								return (
									condition.values &&
									condition.values.ifLanguage &&
									condition.values.ifLanguage !== 'none'
								);
							case 'userRole':
								return (
									condition.values &&
									condition.values.userRole &&
									Array.isArray(
										condition.values.userRole
									) &&
									condition.values.userRole.length > 0
								);
							case 'postAuthor':
								return (
									condition.values &&
									condition.values.postAuthor &&
									condition.values.postAuthor !== 0
								);
							case 'customField':
								return (
									condition.values &&
									condition.values.customFieldName &&
									condition.values.customFieldName !== 'none'
								);
							case 'period':
								return (
									condition.values &&
									condition.values.periodDisplaySetting &&
									condition.values.periodDisplaySetting !==
										'none'
								);
							case 'loginUser':
								return (
									condition.values &&
									condition.values.showOnlyLoginUser === true
								);
							case 'mobileDevice':
								return (
									condition.values &&
									condition.values.showOnlyMobileDevice ===
										true
								);
							default:
								return true; // 不明なタイプは保持
						}
					} )
					.map( ( condition ) => ( {
						id: generateId(),
						conditions: [
							{
								...condition,
								id: condition.id || generateId(),
							},
						],
						operator: 'and',
					} ) );

				// 有効な条件がない場合は、デフォルトの条件グループを作成
				if ( newConditions.length === 0 ) {
					newConditions.push( {
						id: generateId(),
						conditions: [
							{
								id: generateId(),
								type: 'pageType',
								values: { ifPageType: 'none' },
							},
						],
						operator: 'and',
					} );
				}

				setAttributes( { conditions: newConditions } );
				setHasMigrated( true );
				return;
			}

			// 古い属性が存在するかチェック
			const oldAttributes = [
				'ifPageType',
				'ifPostType',
				'ifLanguage',
				'userRole',
				'postAuthor',
				'customFieldName',
				'customFieldRule',
				'customFieldValue',
				'periodDisplaySetting',
				'periodSpecificationMethod',
				'periodDisplayValue',
				'periodReferCustomField',
				'showOnlyLoginUser',
				'showOnlyMobileDevice',
			];

			const hasOldAttributes = oldAttributes.some( ( attr ) =>
				isOldAttributeSet( attr, attributes[ attr ] )
			);

			if ( ! hasOldAttributes ) {
				setHasMigrated( true );
				return;
			}

			// 実際にマイグレーションが必要な場合のみフラグを設定
			setIsMigrating( true );

			try {
				const newConditions = [];

				// 移行対象の条件を定義
				const migrationRules = createMigrationRules( attributes );

				// 各条件を移行
				migrationRules.forEach( ( rule ) => {
					const value = attributes[ rule.attr ];
					if ( rule.condition( value ) ) {
						// 無効な値のチェック
						// 投稿タイプの存在チェックは動的に行うべきだが、
						// 移行処理中は基本的に値を保持する
						const isValidValue = true;

						if ( isValidValue ) {
							newConditions.push(
								createConditionGroup(
									rule.type,
									buildMigrationValues( rule, attributes )
								)
							);
						}
					}
				} );

				// 条件が1つもない場合は、デフォルトのCondition 1を作成
				if ( newConditions.length === 0 ) {
					// デフォルトでは何も制限しない（常に表示）
					newConditions.push(
						createConditionGroup( 'pageType', {
							ifPageType: 'none',
						} )
					);
				}

				// 新しいconditionsを設定し、古い属性をクリアする。
				// 既にクリア済みの属性は書き換えない（無用な変更で投稿が変更済みになるのを防ぐ）
				// Set the new conditions and clear the old attributes. Attributes that are
				// already cleared are left untouched, so that no needless change marks the
				// post as modified.
				const attributesToUpdate = { conditions: newConditions };

				oldAttributes.forEach( ( attr ) => {
					if ( isOldAttributeCleared( attr, attributes[ attr ] ) ) {
						return;
					}
					attributesToUpdate[ attr ] =
						OLD_ATTRIBUTE_CLEARED_VALUES[ attr ];
				} );

				setAttributes( attributesToUpdate );
			} catch ( error ) {
				// eslint-disable-next-line no-console
				console.error( 'Migration failed:', error );
			}
			setHasMigrated( true );
			setIsMigrating( false );
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ hasMigrated ] );

		// 新しい形式を使用している場合に古い属性をクリア（移行後のみ実行）
		useEffect( () => {
			if ( ! hasMigrated ) {
				return;
			}

			if (
				conditions &&
				conditions.length > 0 &&
				conditions[ 0 ] &&
				conditions[ 0 ].conditions.length > 0
			) {
				// 新しい形式が使用されている場合、古い属性をクリア
				const oldAttributesToClear = [
					'ifPageType',
					'ifPostType',
					'ifLanguage',
					'userRole',
					'postAuthor',
					'customFieldName',
					'customFieldRule',
					'customFieldValue',
					'periodDisplaySetting',
					'periodSpecificationMethod',
					'periodDisplayValue',
					'periodReferCustomField',
					'showOnlyLoginUser',
					'showOnlyMobileDevice',
				];

				const hasOldAttributes = oldAttributesToClear.some( ( attr ) =>
					isOldAttributeSet( attr, attributes[ attr ] )
				);

				if ( hasOldAttributes ) {
					// Clearing an old attribute is what switches the PHP evaluation from
					// the legacy attribute path to the conditions path, and the conditions
					// path inverts its whole result with exclusion or with an inverted
					// group. Under such an inversion a condition added inside a group no
					// longer restricts the display on its own, so neither the migration
					// nor the clearing is performed and the block keeps being evaluated
					// with its old attributes. This is decided before the migration,
					// because the switch of the evaluation path happens even when nothing
					// has to be migrated.
					// PHP の判定を旧属性経路から conditions 経路へ切り替えるのは旧属性の
					// クリアであり、conditions 経路は exclusion や inverted で結果全体が反転する。
					// 反転がある状態ではグループ内へ差し込んだ条件が単体で表示を絞らなくなるため、
					// 移行もクリアも行わず旧属性のままの判定を維持する。
					// 経路の切り替えは移行対象が0件でも起きるので、移行より先に判定する
					const hasInvertedGroup = conditions.some(
						( group ) => group?.inverted
					);
					if ( exclusion || hasInvertedGroup ) {
						return;
					}

					// Clearing an old attribute without creating the equivalent condition
					// would silently drop the restriction it holds, so the missing
					// conditions are created from the values that are still set.
					// 対応する条件を作らずに旧属性を消すと、その属性が持っていた制限が
					// 失われてしまうため、値が残っている旧属性から不足している条件を先に作成する
					const migratedConditions = [];
					createMigrationRules( attributes ).forEach( ( rule ) => {
						// 値が残っていない旧属性は移行するものが無い
						// Nothing to migrate when no value is left in the old attribute.
						if ( ! rule.condition( attributes[ rule.attr ] ) ) {
							return;
						}

						migratedConditions.push( {
							type: rule.type,
							values: buildMigrationValues( rule, attributes ),
							rule,
						} );
					} );

					const attributesToUpdate = {};

					if ( migratedConditions.length > 0 ) {
						// 移行した条件は、その種類をまだ持たないグループへ差し込む
						// （詳細は insertMigratedConditions() を参照）。
						// 差し込むグループが無ければ conditions は書き換えない
						// Insert the migrated conditions into the groups that do not hold
						// them yet (see insertMigratedConditions() for the details). The
						// conditions are left untouched when no group needed them.
						const newConditions = insertMigratedConditions(
							conditions,
							migratedConditions
						);
						if ( newConditions ) {
							attributesToUpdate.conditions = newConditions;
						}
					}

					// 既にクリア済みの属性は書き換えない
					// Attributes that are already cleared are left untouched.
					oldAttributesToClear.forEach( ( attr ) => {
						if (
							isOldAttributeCleared( attr, attributes[ attr ] )
						) {
							return;
						}
						attributesToUpdate[ attr ] =
							OLD_ATTRIBUTE_CLEARED_VALUES[ attr ];
					} );

					// 実際に変わる値が無ければ更新しない（投稿が変更済みになるのを防ぐ）
					// Do not update when no value actually changes, so that the post is
					// not marked as modified.
					if ( Object.keys( attributesToUpdate ).length > 0 ) {
						setAttributes( attributesToUpdate );
					}
				}
			}
			// eslint-disable-next-line react-hooks/exhaustive-deps
		}, [ hasMigrated, conditions, exclusion ] );

		const conditionTypes = Object.entries( CONDITION_TYPE_LABELS ).map(
			( [ value, label ] ) => ( {
				value,
				label,
			} )
		);

		const ifPageTypes = PAGE_TYPE_DEFINITIONS.map( ( def ) => {
			return {
				value: def.value,
				label: def.func
					? `${ def.label } ( ${ def.func } )`
					: def.label,
			};
		} );

		const pageTypeSimpleLabelMap = useMemo( () => {
			return PAGE_TYPE_DEFINITIONS.reduce( ( map, def ) => {
				return {
					...map,
					[ def.value ]: def.label,
				};
			}, {} );
		}, [] );

		const userRoles = useMemo( () => {
			try {
				const result = Object.entries(
					vkDynamicIfBlockLocalizeData?.userRoles || {}
				).map( ( [ key, label ] ) => ( {
					value: key,
					label,
				} ) );
				return result;
			} catch ( error ) {
				return [];
			}
		}, [] );

		const userSelectOptions = useMemo( () => {
			return vkDynamicIfBlockLocalizeData?.userSelectOptions || [];
		}, [] );

		const addCondition = () => {
			const newCondition = {
				id: generateId(),
				type: BLOCK_CONFIG.defaultConditionType,
				values: {},
			};

			if ( conditions.length === 0 ) {
				setAttributes( {
					conditions: [
						{
							id: generateId(),
							conditions: [ newCondition ],
							operator: BLOCK_CONFIG.defaultOperator,
						},
					],
				} );
			} else {
				const newConditions = [ ...conditions ];
				newConditions[ 0 ] = {
					...newConditions[ 0 ],
					conditions: [
						...newConditions[ 0 ].conditions,
						newCondition,
					],
				};
				setAttributes( { conditions: newConditions } );
			}
		};

		const addConditionGroup = () => {
			const newConditionGroup = {
				id: generateId(),
				conditions: [
					{
						id: generateId(),
						type: BLOCK_CONFIG.defaultConditionType,
						values: {},
					},
				],
				operator: 'or',
			};

			const newConditions = [ ...conditions, newConditionGroup ];
			setAttributes( {
				conditions: newConditions,
			} );
		};

		const updateCondition = ( groupIndex, conditionIndex, updates ) => {
			if (
				! Array.isArray( conditions ) ||
				groupIndex < 0 ||
				conditionIndex < 0 ||
				! updates
			) {
				return;
			}

			updateConditionAt( groupIndex, conditionIndex, ( condition ) => {
				// 条件タイプが変更された場合、適切なデフォルト値を設定
				let newValues = condition.values;
				if ( updates.type && updates.type !== condition.type ) {
					if ( updates.type === 'pageType' ) {
						newValues = {
							ifPageType: 'none',
							allPages: false,
							pageIds: []
						};
					} else if ( updates.type === 'postType' ) {
						newValues = { ifPostType: 'none' };
					} else if ( updates.type === 'userRole' ) {
						newValues = { userRole: [] };
					} else if ( updates.type === 'language' ) {
						newValues = { ifLanguage: '' };
					} else if ( updates.type === 'postAuthor' ) {
						newValues = { postAuthor: 0 };
					} else if ( updates.type === 'taxonomy' ) {
						newValues = {
							taxonomy: 'none',
							termIds: [],
						};
					} else if ( updates.type === 'period' ) {
						newValues = {
							periodDisplaySetting: 'none',
							periodSpecificationMethod: 'direct',
							periodDisplayValue: '',
							periodReferCustomField: '',
						};
					} else if ( updates.type === 'mobileDevice' ) {
						// Use "No restriction" as the unrestricted default value
						// (aligning with the other condition types prevents the
						// bug where the value became empty right after switching,
						// making the selection appear to change unintentionally).
						// 「指定なし」を無制限相当のデフォルト値にする
						// （他の条件タイプと揃えることで、切り替え直後に
						// 値が空になり選択肢が意図せず変わって見える不具合を防ぐ）
						newValues = { showOnlyMobileDevice: 'none' };
					} else if ( updates.type === 'postField' ) {
						newValues = { postField: 'none' };
					} else {
						newValues = {};
					}
				}

				return {
					...condition,
					...updates,
					values: newValues,
				};
			} );
		};

		const updateConditionValue = (
			groupIndex,
			conditionIndex,
			key,
			value
		) => {
			if (
				! Array.isArray( conditions ) ||
				groupIndex < 0 ||
				conditionIndex < 0
			) {
				return;
			}

			updateConditionAt( groupIndex, conditionIndex, ( condition ) => {
				const newValues = { ...condition.values, [ key ]: value };

				// ifPageTypeがis_pageに変更された場合、allPagesとpageIdsのデフォルト値を設定
				if ( key === 'ifPageType' && value === 'is_page' ) {
					newValues.allPages = true; // デフォルトでAll Pagesをチェック状態にする
					newValues.pageIds = []; // 個別ページ選択をクリア
				}

				return {
					...condition,
					values: newValues,
				};
			} );
		};

		const renderConditionSettings = (
			condition = {},
			groupIndex = 0,
			conditionIndex = 0
		) => {
			const { type = '', values = {} } = condition;

			const updateValue = ( key, value ) =>
				updateConditionValue( groupIndex, conditionIndex, key, value );

			// 共通のパネル設定
			const renderPageHierarchy = () => (
				<SelectControl
					label={ __( 'Page Hierarchy', 'vk-dynamic-if-block' ) }
					help={ __(
						'Narrows down by whether the page being viewed has a parent page or child pages.',
						'vk-dynamic-if-block'
					) }
					value={ values.pageHierarchyType || 'none' }
					options={ PAGE_HIERARCHY_OPTIONS }
					onChange={ ( value ) =>
						updateValue( 'pageHierarchyType', value )
					}
					__next40pxDefaultSize={ true }
					__nextHasNoMarginBottom={ true }
				/>
			);

			// Show the scope settings only when specific pages are selected.
			// 個別ページが選ばれているときだけ、範囲の設定を表示する。
			const renderPageScope = () => {
				if (
					values.allPages ||
					! Array.isArray( values.pageIds ) ||
					! values.pageIds.length
				) {
					return null;
				}
				const scope = PAGE_SELECTION_SCOPE_OPTIONS.some(
					( option ) => option.value === values.pageSelectionScope
				)
					? values.pageSelectionScope
					: 'selected';
				return (
					<>
						<SelectControl
							label={ __(
								'Range of pages to display',
								'vk-dynamic-if-block'
							) }
							help={ __(
								'To also display on pages under the selected pages, choose how many levels to include.',
								'vk-dynamic-if-block'
							) }
							value={ scope }
							options={ PAGE_SELECTION_SCOPE_OPTIONS }
							onChange={ ( value ) =>
								updateValue( 'pageSelectionScope', value )
							}
							__next40pxDefaultSize={ true }
							__nextHasNoMarginBottom={ true }
						/>
						{ scope !== 'selected' && (
							<ToggleControl
								label={ __(
									'Do not display on the pages checked above',
									'vk-dynamic-if-block'
								) }
								help={ __(
									'Applies to every checked page, even when one of them is under another.',
									'vk-dynamic-if-block'
								) }
								checked={ values.excludeSelectedPages === true }
								onChange={ ( checked ) =>
									updateValue(
										'excludeSelectedPages',
										checked
									)
								}
								__nextHasNoMarginBottom={ true }
							/>
						) }
					</>
				);
			};

			const renderers = {
				pageType: () => (
					<>
						<SelectControl
							label={ __( 'Page Type', 'vk-dynamic-if-block' ) }
							value={ values.ifPageType || 'none' }
							options={ ifPageTypes }
							onChange={ ( value ) => {
								updateValue( 'ifPageType', value );
							} }
							__next40pxDefaultSize={ true }
							__nextHasNoMarginBottom={ true }
						/>
						{ ( values.ifPageType === 'is_page' || values.ifPageType === 'page' ) && (
							<>
								<div className="vkdif__page-selection">
									<BaseControl
										label={ __( 'Select Pages', 'vk-dynamic-if-block' ) }
										__nextHasNoMarginBottom
									>
										<div
											style={ {
												maxHeight: '200px',
												overflowY: 'auto',
												border: '1px solid #ddd',
												borderRadius: '4px',
												padding: '8px',
												backgroundColor: '#fff'
											} }
										>
											<CheckboxControl
												label={ __( 'All pages', 'vk-dynamic-if-block' ) }
												checked={
													values.allPages === true
												}
												onChange={ ( checked ) => {
													// 一度に両方の値を更新
													updateConditionAt( groupIndex, conditionIndex, ( condition ) => {
														const newValues = { ...condition.values };
														newValues.allPages = checked;
														if ( checked ) {
															newValues.pageIds = [];
														}
														return {
															...condition,
															values: newValues,
														};
													} );
												} }
												__nextHasNoMarginBottom
											/>
											<hr style={ { margin: '8px 0', border: 'none', borderTop: '1px solid #ddd' } } />
											{ ( vkDynamicIfBlockLocalizeData?.pageSelectOptions || [] ).map( ( page ) => (
												<CheckboxControl
													key={ page.value }
													label={ page.label }
													checked={ ( values.pageIds || [] ).includes( page.value ) }
													disabled={ values.allPages || false }
													onChange={ ( checked ) => {
														const currentPageIds = values.pageIds || [];
														const newPageIds = checked
															? [ ...currentPageIds, page.value ]
															: currentPageIds.filter( ( id ) => id !== page.value );

														// 一度に両方の値を更新
														updateConditionAt( groupIndex, conditionIndex, ( condition ) => {
															const newValues = { ...condition.values };
															newValues.pageIds = newPageIds;

															// 個別ページが選択された場合、「全ての固定ページ」のチェックを外す
															if ( checked ) {
																newValues.allPages = false;
															} else {
																// 個別ページのチェックを外した場合、すべての個別ページが選択されていない場合は「全ての固定ページ」をチェック状態にする
																if ( newPageIds.length === 0 ) {
																	newValues.allPages = true;
																}
															}

															return {
																...condition,
																values: newValues,
															};
														} );
													} }
													__nextHasNoMarginBottom
												/>
											) ) }
										</div>
									</BaseControl>
									{ renderPageScope() }
								</div>
								{ renderPageHierarchy() }
							</>
						) }
					</>
				),
				postType: () => (
					<>
						<SelectControl
							label={ __( 'Post Type', 'vk-dynamic-if-block' ) }
							value={ values.ifPostType || 'none' }
							options={
								vkDynamicIfBlockLocalizeData?.postTypeSelectOptions ||
								[]
							}
							onChange={ ( value ) =>
								updateValue( 'ifPostType', value )
							}
							__next40pxDefaultSize={ true }
							__nextHasNoMarginBottom={ true }
						/>
						{ values.ifPostType === 'page' &&
							renderPageHierarchy() }
					</>
				),
				language: () => {
					const allLanguages =
						vkDynamicIfBlockLocalizeData?.languageSelectOptions ||
						[];
					const currentSiteLanguage =
						vkDynamicIfBlockLocalizeData?.currentSiteLanguage || '';
					const sortedLanguages = sortLanguages(
						allLanguages,
						currentSiteLanguage
					);

					return (
						<SelectControl
							label={ _x(
								'Language',
								'Select a language',
								'vk-dynamic-if-block'
							) }
							value={ values.ifLanguage || '' }
							options={ sortedLanguages }
							onChange={ ( value ) =>
								updateValue( 'ifLanguage', value )
							}
							__next40pxDefaultSize={ true }
							__nextHasNoMarginBottom={ true }
						/>
					);
				},
				userRole: () => {
					try {
						// valuesが無効な場合は何も表示しない
						if ( ! values ) {
							return (
								<BaseControl
									__nextHasNoMarginBottom
									className="dynamic-if-user-role"
								>
									<p>
										{ __(
											'No values available',
											'vk-dynamic-if-block'
										) }
									</p>
								</BaseControl>
							);
						}

						// userRolesが配列でない場合は空配列を使用
						const roles = Array.isArray( userRoles )
							? userRoles
							: [];
						// values.userRoleが配列でない場合は配列に変換
						let currentUserRoles = [];
						if ( Array.isArray( values.userRole ) ) {
							currentUserRoles = values.userRole;
						} else if ( values.userRole ) {
							currentUserRoles = [ values.userRole ];
						}

						// rolesが空の場合は何も表示しない
						if ( roles.length === 0 ) {
							return (
								<BaseControl
									__nextHasNoMarginBottom
									className="dynamic-if-user-role"
								>
									<p>
										{ __(
											'No user roles available',
											'vk-dynamic-if-block'
										) }
									</p>
								</BaseControl>
							);
						}

						return (
							<BaseControl
								__nextHasNoMarginBottom
								className="dynamic-if-user-role"
							>
								{ roles.map( ( role, index ) => {
									// roleが無効な場合はスキップ
									if ( ! role || ! role.value ) {
										return (
											<div
												key={ `empty-${ index }` }
											></div>
										);
									}

									// role.valueが無効な場合はスキップ
									if (
										! role.value ||
										typeof role.value !== 'string'
									) {
										return (
											<div
												key={ `invalid-${ index }` }
											></div>
										);
									}

									return (
										<CheckboxControl
											__nextHasNoMarginBottom
											key={ role.value || index }
											label={ role.label || '' }
											checked={ currentUserRoles.includes(
												role.value
											) }
											onChange={ ( checked ) => {
												const newRoles = checked
													? [
															...currentUserRoles,
															role.value,
													  ]
													: currentUserRoles.filter(
															( r ) =>
																r !== role.value
													  );
												updateValue(
													'userRole',
													newRoles
												);
											} }
										/>
									);
								} ) }
							</BaseControl>
						);
					} catch ( error ) {
						return (
							<BaseControl
								__nextHasNoMarginBottom
								className="dynamic-if-user-role"
							>
								<p>
									{ __(
										'Error loading user roles',
										'vk-dynamic-if-block'
									) }
								</p>
							</BaseControl>
						);
					}
				},
				postAuthor: () => (
					<SelectControl
						label={ __( 'Post Author', 'vk-dynamic-if-block' ) }
						value={ values.postAuthor || 0 }
						options={ userSelectOptions }
						onChange={ ( value ) =>
							updateValue( 'postAuthor', parseInt( value ) || 0 )
						}
						__next40pxDefaultSize={ true }
						__nextHasNoMarginBottom={ true }
					/>
				),
				customField: () => (
					<>
						<TextControl
							label={ __(
								'Custom Field Name',
								'vk-dynamic-if-block'
							) }
							value={ values.customFieldName || '' }
							onChange={ ( value ) =>
								updateValue( 'customFieldName', value )
							}
						/>
						{ values.customFieldName && (
							<>
								<SelectControl
									label={ __(
										'Custom Field Rule',
										'vk-dynamic-if-block'
									) }
									value={ values.customFieldRule || '' }
									options={ CUSTOM_FIELD_RULES }
									onChange={ ( value ) =>
										updateValue( 'customFieldRule', value )
									}
									__next40pxDefaultSize={ true }
									__nextHasNoMarginBottom={ true }
								/>
								{ values.customFieldRule === 'valueEquals' && (
									<TextControl
										label={ __(
											'Custom Field Value',
											'vk-dynamic-if-block'
										) }
										value={ values.customFieldValue || '' }
										onChange={ ( value ) =>
											updateValue(
												'customFieldValue',
												value
											)
										}
									/>
								) }
							</>
						) }
					</>
				),
				postField: () => (
					<SelectControl
						label={ __( 'Field', 'vk-dynamic-if-block' ) }
						value={ values.postField || 'none' }
						options={ POST_FIELD_OPTIONS }
						onChange={ ( value ) =>
							updateValue( 'postField', value )
						}
						help={
							values.postField === 'excerpt'
								? __(
										'Only an excerpt entered in the Excerpt field counts, not text generated automatically from the content.',
										'vk-dynamic-if-block'
								  )
								: undefined
						}
						__next40pxDefaultSize={ true }
						__nextHasNoMarginBottom={ true }
					/>
				),
				period: () => (
					<>
						<SelectControl
							label={ __(
								'Display Period Setting',
								'vk-dynamic-if-block'
							) }
							value={ values.periodDisplaySetting || 'none' }
							options={ PERIOD_SETTINGS }
							onChange={ ( value ) =>
								updateValue( 'periodDisplaySetting', value )
							}
							__next40pxDefaultSize={ true }
							__nextHasNoMarginBottom={ true }
						/>
						{ values.periodDisplaySetting &&
							values.periodDisplaySetting !== 'none' && (
								<>
									<SelectControl
										label={ __(
											'Period specification method',
											'vk-dynamic-if-block'
										) }
										value={
											values.periodSpecificationMethod ||
											'direct'
										}
										options={ PERIOD_METHODS }
										onChange={ ( value ) =>
											updateValue(
												'periodSpecificationMethod',
												value
											)
										}
										__next40pxDefaultSize={ true }
										__nextHasNoMarginBottom={ true }
									/>
									{ ( values.periodSpecificationMethod === 'direct' ||
										! values.periodSpecificationMethod ) && (
										<TextControl
											label={ __(
												'Value for the specified period',
												'vk-dynamic-if-block'
											) }
											type={
												values.periodDisplaySetting ===
												'daysSincePublic'
													? 'number'
													: 'datetime-local'
											}
											step={
												values.periodDisplaySetting ===
												'daysSincePublic'
													? 1
													: 60
											}
											value={
												values.periodDisplayValue || ''
											}
											onChange={ ( value ) =>
												updateValue(
													'periodDisplayValue',
													value
												)
											}
										/>
									) }
									{ values.periodSpecificationMethod ===
										'referCustomField' && (
										<>
											<TextControl
												label={ __(
													'Referenced custom field name',
													'vk-dynamic-if-block'
												) }
												value={
													values.periodReferCustomField ||
													''
												}
												onChange={ ( value ) =>
													updateValue(
														'periodReferCustomField',
														value
													)
												}
											/>
											{ ! values.periodReferCustomField && (
												<div className="vkdif__alert vkdif__alert-warning">
													{ __(
														'Enter the name of the custom field you wish to reference.',
														'vk-dynamic-if-block'
													) }
												</div>
											) }
										</>
									) }
								</>
							) }
					</>
				),
				loginUser: () => (
					<ToggleControl
						label={ __(
							'Displayed only for logged-in users.',
							'vk-dynamic-if-block'
						) }
						checked={ values.showOnlyLoginUser || false }
						onChange={ ( checked ) =>
							updateValue( 'showOnlyLoginUser', checked )
						}
						__nextHasNoMarginBottom={ true }
					/>
				),
				taxonomy: () => {
					const taxonomies =
						vkDynamicIfBlockLocalizeData?.taxonomySelectOptions ||
						[];
					const terms =
						vkDynamicIfBlockLocalizeData?.termSelectOptions || {};
					const selectedTaxonomy = values.taxonomy || 'none';
					const availableTerms =
						selectedTaxonomy && selectedTaxonomy !== 'none'
							? terms[ selectedTaxonomy ] || []
							: [];
					const selectedTerms = Array.isArray( values.termIds )
						? values.termIds
						: [];

					return (
						<>
							<SelectControl
								label={ __(
									'Taxonomy',
									'vk-dynamic-if-block'
								) }
								value={ selectedTaxonomy }
								options={ [
									{
										value: 'none',
										label: __(
											'No restriction',
											'vk-dynamic-if-block'
										),
									},
									...taxonomies,
								] }
								onChange={ ( value ) => {
									// タクソノミーが変更されたらタームIDも同時にクリア
									updateConditionAt(
										groupIndex,
										conditionIndex,
										( currentCondition ) => ( {
											...currentCondition,
											values: {
												...currentCondition.values,
												taxonomy: value,
												termIds: [],
											},
										} )
									);
								} }
								__next40pxDefaultSize={ true }
								__nextHasNoMarginBottom={ true }

							/>
							{ selectedTaxonomy &&
								selectedTaxonomy !== 'none' && (
									<SelectControl
										label={ __(
											'Select Term',
											'vk-dynamic-if-block'
										) }
										value={ selectedTerms[ 0 ] || '' }
										options={ [
											{
												value: '',
												label: __(
													'No restriction',
													'vk-dynamic-if-block'
												),
											},
											...availableTerms,
										] }
										onChange={ ( value ) => {
											// タームが変更されたら完全にリセット
											updateValue(
												'termIds',
												value ? [ value ] : []
											);
										} }
										__next40pxDefaultSize={ true }
										__nextHasNoMarginBottom={ true }
									/>
								) }
						</>
					);
				},
				mobileDevice: () => (
					<SelectControl
						label={ __( 'Device Type', 'vk-dynamic-if-block' ) }
						value={ normalizeMobileDeviceValue(
							values.showOnlyMobileDevice
						) }
						options={ MOBILE_DEVICE_OPTIONS }
						onChange={ ( value ) =>
							updateValue( 'showOnlyMobileDevice', value )
						}
						__next40pxDefaultSize={ true }
						__nextHasNoMarginBottom={ true }
					/>
				),
			};

			return renderers[ type ]?.() || null;
		};

		// 共通のラベル生成関数
		const generateLabelFromValues = (
			values = {},
			options = [],
			valueKey = '',
			useSimpleLabel = false,
			simpleLabelSource = null
		) => {
			const value = values[ valueKey ];
			if ( ! value || ! Array.isArray( options ) ) {
				return null;
			}

			const option = options.find( ( o ) => o?.value === value );

			if ( useSimpleLabel ) {
				let simpleLabel;
				if ( typeof simpleLabelSource === 'function' ) {
					simpleLabel = simpleLabelSource( option, value );
				} else if ( simpleLabelSource && typeof simpleLabelSource === 'object' ) {
					simpleLabel = simpleLabelSource[ value ];
				}

				if ( simpleLabel ) {
					return simpleLabel;
				}
			}

			return option?.label || value;
		};

		const generateLabels = useMemo( () => {
			try {
				if ( ! Array.isArray( conditions ) || ! conditions.length ) {
					return exclusion
						? `${ __( '!', 'vk-dynamic-if-block' ) } ${ __(
								'No conditions set',
								'vk-dynamic-if-block'
						  ) }`
						: __( 'No conditions set', 'vk-dynamic-if-block' );
				}

				const groupLabels = conditions
					.filter(
						( group ) =>
							group &&
							group.conditions &&
							Array.isArray( group.conditions )
					)
					.map( ( group ) => {
						const { conditions: groupConditions = [] } =
							group || {};
						if ( ! groupConditions.length ) {
							return null;
						}

						const condition = groupConditions[ 0 ];
						if ( ! condition?.type ) {
							return null;
						}

						const { values = {} } = condition;
						const labelMap = {
							pageType: () => {
								const pageTypeLabel = generateLabelFromValues(
									values,
									ifPageTypes,
									'ifPageType',
									true,
									pageTypeSimpleLabelMap
								);

								// is_pageが選択されている場合の特別な処理
								if (values.ifPageType === 'is_page') {
									const allPages = values.allPages;
									const pageIds = values.pageIds;

									// 特定のページが選択されている場合（全ての固定ページではない場合）
									if (!allPages && pageIds && Array.isArray(pageIds) && pageIds.length > 0) {
										const hierarchyLabel =
											values.pageHierarchyType &&
											values.pageHierarchyType !== 'none'
												? generateLabelFromValues(
														values,
														PAGE_HIERARCHY_OPTIONS,
														'pageHierarchyType'
												  )
												: null;

										let specificPageLabel = __(
											'Specific pages only',
											'vk-dynamic-if-block'
										);
										if (
											values.pageSelectionScope ===
											'direct_children'
										) {
											specificPageLabel =
												values.excludeSelectedPages ===
												true
													? __(
															'Child pages of specific pages only',
															'vk-dynamic-if-block'
													  )
													: __(
															'Specific pages and their child pages',
															'vk-dynamic-if-block'
													  );
										} else if (
											values.pageSelectionScope ===
											'all_descendants'
										) {
											specificPageLabel =
												values.excludeSelectedPages ===
												true
													? __(
															'Subpages of specific pages only',
															'vk-dynamic-if-block'
													  )
													: __(
															'Specific pages and all subpages',
															'vk-dynamic-if-block'
													  );
										}

										return hierarchyLabel
											? `${ pageTypeLabel } (${ hierarchyLabel }, ${ specificPageLabel })`
											: `${ pageTypeLabel } (${ specificPageLabel })`;
									}
								}

								const hierarchyLabel =
									values.ifPageType === 'is_page' &&
									values.pageHierarchyType &&
									values.pageHierarchyType !== 'none'
										? generateLabelFromValues(
												values,
												PAGE_HIERARCHY_OPTIONS,
												'pageHierarchyType'
										  )
										: null;
								return hierarchyLabel
									? `${ pageTypeLabel } (${ hierarchyLabel })`
									: pageTypeLabel;
							},
							postType: () => {
								const postTypeLabel = generateLabelFromValues(
									values,
									vkDynamicIfBlockLocalizeData?.postTypeSelectOptions ||
										[],
									'ifPostType'
								);
								const hierarchyLabel =
									values.ifPostType === 'page' &&
									values.pageHierarchyType &&
									values.pageHierarchyType !== 'none'
										? generateLabelFromValues(
												values,
												PAGE_HIERARCHY_OPTIONS,
												'pageHierarchyType'
										  )
										: null;
								return hierarchyLabel
									? `${ postTypeLabel } (${ hierarchyLabel })`
									: postTypeLabel;
							},
							language: () =>
								generateLabelFromValues(
									values,
									vkDynamicIfBlockLocalizeData?.languageSelectOptions ||
										[],
									'ifLanguage'
								),
							userRole: () => {
								try {
									const selectedRoles = values.userRole || [];
									// selectedRolesが配列でない場合は配列に変換
									let roles = [];
									if ( Array.isArray( selectedRoles ) ) {
										roles = selectedRoles;
									} else if ( selectedRoles ) {
										roles = [ selectedRoles ];
									}
									if ( ! roles.length ) {
										return __(
											'No user roles selected',
											'vk-dynamic-if-block'
										);
									}
									// userRolesが配列でない場合は空配列を使用
									let availableRoles = [];
									if ( Array.isArray( userRoles ) ) {
										availableRoles = userRoles;
									}
									const result = roles
										.map( ( role ) => {
											if ( ! role ) {
												return '';
											}
											const foundRole =
												availableRoles.find(
													( r ) => r.value === role
												);
											return foundRole?.label || role;
										} )
										.filter( Boolean )
										.join( ', ' );
									return (
										result ||
										__(
											'Unknown user roles',
											'vk-dynamic-if-block'
										)
									);
								} catch ( error ) {
									return __(
										'Error generating user role label',
										'vk-dynamic-if-block'
									);
								}
							},
							postAuthor: () =>
								generateLabelFromValues(
									values,
									userSelectOptions,
									'postAuthor'
								),
							customField: () => values.customFieldName || null,
							postField: () => {
								// Return null for 'none' and unknown fields so the caller shows No restriction.
								// 'none' と未知の項目は null を返し、呼び出し側で「制限なし」を表示する
								return (
									POST_FIELD_OPTIONS.find(
										( option ) =>
											option.value !== 'none' &&
											option.value === values.postField
									)?.label || null
								);
							},
							period: () =>
								values.periodDisplaySetting &&
								values.periodDisplaySetting !== 'none'
									? values.periodDisplaySetting
									: null,
							loginUser: () =>
								values.showOnlyLoginUser
									? __(
											'Login User Only',
											'vk-dynamic-if-block'
									  )
									: null,
							taxonomy: () => {
								try {
									const taxonomy = values.taxonomy;
									const termIds = values.termIds || [];

									if ( ! taxonomy || taxonomy === 'none' ) {
										return null;
									}

									const taxonomies =
										vkDynamicIfBlockLocalizeData?.taxonomySelectOptions ||
										[];
									const terms =
										vkDynamicIfBlockLocalizeData?.termSelectOptions ||
										{};
									const taxonomyLabel =
										taxonomies.find(
											( t ) => t.value === taxonomy
										)?.label || taxonomy;
									const availableTerms =
										terms[ taxonomy ] || [];

									const selectedTermLabels = termIds
										.map( ( termId ) => {
											const term = availableTerms.find(
												( t ) =>
													t.value ===
													parseInt( termId )
											);
											return term?.label || '';
										} )
										.filter( Boolean )
										.join( ', ' );

									if ( ! selectedTermLabels ) {
										return `${ taxonomyLabel } (${ __(
											'No terms selected',
											'vk-dynamic-if-block'
										) })`;
									}

									return `${ taxonomyLabel }: ${ selectedTermLabels }`;
								} catch ( error ) {
									return __(
										'Error generating taxonomy label',
										'vk-dynamic-if-block'
									);
								}
							},
							// condition.type is 'mobileDevice', so the labelMap key
							// must match it (fixed a bug where the old key
							// 'showOnlyMobileDevice' didn't match and the label
							// was never shown).
							// condition.type は 'mobileDevice' のため、
							// labelMap のキーもそれに合わせる
							// （旧キー 'showOnlyMobileDevice' では一致せず
							// ラベルが表示されない不具合があったため修正）
							mobileDevice: () => {
								const deviceType = normalizeMobileDeviceValue(
									values.showOnlyMobileDevice
								);
								// Return null for 'none' so the caller shows No restriction;
								// look up configured labels from MOBILE_DEVICE_OPTIONS.
								// 'none' は null を返し、呼び出し側で「制限なし」を表示する
								// 設定済みのラベルは MOBILE_DEVICE_OPTIONS から参照する
								if ( deviceType === 'none' ) {
									return null;
								}
								return (
									MOBILE_DEVICE_OPTIONS.find(
										( option ) =>
											option.value === deviceType
									)?.label ?? null
								);
							},
						};

						const label = labelMap[ condition.type ]
							? labelMap[ condition.type ]() ||
							  __( 'No restriction', 'vk-dynamic-if-block' )
							: condition.type;
						return label || null;
					} )
					.filter( Boolean );

				if ( ! groupLabels.length ) {
					return exclusion
						? `${ __( '!', 'vk-dynamic-if-block' ) } ${ __(
								'No conditions set',
								'vk-dynamic-if-block'
						  ) }`
						: __( 'No conditions set', 'vk-dynamic-if-block' );
				}

				// 各Conditionのラベルを結合
				const labelsString = groupLabels.join(
					` ${ conditionOperator?.toUpperCase() || 'AND' } `
				);

				return exclusion
					? `${ __( '!', 'vk-dynamic-if-block' ) } ${ labelsString }`
					: labelsString;
			} catch ( error ) {
				return __( 'Error generating labels', 'vk-dynamic-if-block' );
			}
		}, [
			conditions,
			conditionOperator,
			exclusion,
			ifPageTypes,
			userRoles,
			userSelectOptions,
		] );

		return (
			<div { ...useBlockProps( { className: BLOCK_CONFIG.className } ) }>
				<InspectorControls>
					<PanelBody
						title={ __(
							'Display Conditions',
							'vk-dynamic-if-block'
						) }
						className={ 'vkdif' }
					>
						{ ( () => {
							if ( isMigrating ) {
								return (
									<div>
										<p>
											{ __(
												'Migrating block structure…',
												'vk-dynamic-if-block'
											) }
										</p>
									</div>
								);
							}

							// A block that has never been configured keeps the default
							// single group with no condition inside, so that state is
							// treated as empty as well. addCondition() adds the
							// condition into the existing group.
							// 一度も設定されていないブロックは、条件を持たない既定の
							// グループが1つだけある状態になるため、これも未設定として扱う。
							// addCondition() は既存のグループへ条件を追加する
							const hasNoConditionRow =
								Array.isArray( conditions ) &&
								conditions.length === 1 &&
								! conditions[ 0 ]?.conditions?.length;
							if (
								conditions &&
								Array.isArray( conditions ) &&
								( conditions.length === 0 || hasNoConditionRow )
							) {
								return (
									<div>
										<BaseControl
											__nextHasNoMarginBottom
											className="dynamic-if-add-condition"
										>
											<p>
												{ __(
													'No conditions set. Add a condition to control display.',
													'vk-dynamic-if-block'
												) }
											</p>
											<Button
												variant="primary"
												onClick={ addCondition }
											>
												{ __(
													'Add Condition',
													'vk-dynamic-if-block'
												) }
											</Button>
										</BaseControl>
										<ToggleControl
											label={ __(
												'Exclusion designation',
												'vk-dynamic-if-block'
											) }
											checked={ exclusion }
											onChange={ ( checked ) =>
												setAttributes( {
													exclusion: checked,
												} )
											}
											__nextHasNoMarginBottom={ true }
										/>
									</div>
								);
							}

							return (
								<>
									{ conditions &&
										Array.isArray( conditions ) &&
										conditions.map(
											( group, groupIndex ) => (
												<div
													key={ group.id }
													className="vkdif__group"
												>
													<div className="vkdif__group-conditions">
														{ group.conditions &&
															Array.isArray(
																group.conditions
															) &&
															group.conditions.map(
																(
																	condition,
																	conditionIndex
																) => {
																	// 全ての条件タイプを選択可能
																	const availableConditionTypes =
																		conditionTypes;
																	return (
																		<div
																			key={
																				condition.id
																			}
																			className="vkdif__condition"
																		>
																			<div className="vkdif__condition-header">
																				<SelectControl
																					label={ __(
																						'Condition Type',
																						'vk-dynamic-if-block'
																					) }
																					value={
																						condition.type
																					}
																					options={
																						availableConditionTypes
																					}
																					onChange={ (
																						value
																					) =>
																						updateCondition(
																							groupIndex,
																							conditionIndex,
																							{
																								type: value,
																								values: {},
																							}
																						)
																					}
																					__next40pxDefaultSize={ true }
																					__nextHasNoMarginBottom={ true }
																				/>
																			</div>
																			<div className="vkdif__condition-settings">
																				{ renderConditionSettings(
																					condition,
																					groupIndex,
																					conditionIndex
																				) }
																			</div>
																		</div>
																	);
																}
															) }
													</div>
													<Button
														variant="secondary"
														isDestructive
														onClick={ () => {
															const newConditions =
																[
																	...conditions,
																];
															newConditions.splice(
																groupIndex,
																1
															);
															setAttributes( {
																conditions:
																	newConditions,
															} );
														} }
													>
														{ __(
															'Remove Condition',
															'vk-dynamic-if-block'
														) }
													</Button>
												</div>
											)
										) }
									<BaseControl
										__nextHasNoMarginBottom
										className="dynamic-if-add-condition"
									>
										<Button
											variant="secondary"
											onClick={ addConditionGroup }
											className="vkdif__add-condition"
										>
											{ __(
												'Add Condition',
												'vk-dynamic-if-block'
											) }
										</Button>
									</BaseControl>
									{ conditions &&
										Array.isArray( conditions ) &&
										conditions.length > 1 && (
											<SelectControl
												label={ __(
													'Condition Operator',
													'vk-dynamic-if-block'
												) }
												value={ conditionOperator }
												options={ CONDITION_OPERATORS }
												onChange={ ( value ) =>
													setAttributes( {
														conditionOperator:
															value,
													} )
												}
												__next40pxDefaultSize={ true }
												__nextHasNoMarginBottom={ true }
											/>
										) }
									<ToggleControl
										label={ __(
											'Exclusion designation',
											'vk-dynamic-if-block'
										) }
										checked={ exclusion }
										onChange={ ( checked ) =>
											setAttributes( {
												exclusion: checked,
											} )
										}
										__nextHasNoMarginBottom={ true }
									/>
									<div className="alert alert-info">{__( 'By placing a Dynamic If -Else block inside a Dynamic If block, you can specify the elements to display if the conditions are not met.', 'vk-dynamic-if-block' )}</div>
								</>
							);
						} )() }
					</PanelBody>
				</InspectorControls>
				<div className="vk-dynamic-if-block__label">
					<span>
						{ generateLabels ||
							__( 'No conditions set', 'vk-dynamic-if-block' ) }
					</span>
				</div>
				{ /*
				 * On the front end this block outputs no wrapper, and its inner blocks are laid out by the parent.
				 * フロントではこのブロックは外枠を出さず、中のブロックは親のレイアウトで並ぶ。
				 */ }
				<InnerBlocks
					template={ innerBlocksTemplateProp }
					layout={ getInnerBlocksLayout( parentLayout ) }
				/>
			</div>
		);
	},

	save() {
		return <InnerBlocks.Content />;
	},
} );

// Elseブロックを登録
registerBlockType( 'vk-blocks/dynamic-if-else', {
	apiVersion: 3,
	title: __( 'Dynamic If - Else', 'vk-dynamic-if-block' ),
	icon: <Icon />,
	category: 'theme',
	parent: [ 'vk-blocks/dynamic-if' ],
	attributes: {},
	supports: {
		contentRole: true,
		html: false,
		innerBlocks: true,
	},
	...innerBlocksTemplateSettings,
	deprecated: [
		{
			// v1.4.1以前のバージョン（ラベル付き）
			attributes: {},
			save() {
				return (
					<div className="vk-dynamic-if-else-block">
						<div className="vk-dynamic-if-else-block__label">
							<span>Else</span>
						</div>
						<div className="vk-dynamic-if-else-block__content">
							<InnerBlocks.Content />
						</div>
					</div>
				);
			},
		},
		// 将来的に新しいsaveが追加される場合は、ここに追加
	],
	edit: function Edit( { __unstableParentLayout: parentLayout } ) {
		return (
			<div
				{ ...useBlockProps( {
					className: 'vk-dynamic-if-else-block',
				} ) }
			>
				<div className="vk-dynamic-if-else-block__label">
					<span>
						{ __(
							'When conditions are not met',
							'vk-dynamic-if-block'
						) }
					</span>
				</div>
				<div className="vk-dynamic-if-else-block__content">
					<InnerBlocks
						template={ innerBlocksTemplateProp }
						layout={ getInnerBlocksLayout( parentLayout ) }
						renderAppender={ () => null }
					/>
				</div>
			</div>
		);
	},

	save() {
		return (
			<div className="vk-dynamic-if-else-block">
				<div className="vk-dynamic-if-else-block__content">
					<InnerBlocks.Content />
				</div>
			</div>
		);
	},
} );
