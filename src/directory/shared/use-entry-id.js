/**
 * The directory entry ID to preview a block against, or 0 when there isn't one
 * (e.g. editing a template in the Site Editor, where `getCurrentPostId()`
 * returns the template's string id).
 */

import { useSelect } from '@wordpress/data';
import { store as editorStore } from '@wordpress/editor';

/**
 * @param {number|undefined} contextPostId `context.postId` when the block sits
 *                                         inside a post-template.
 * @return {number} A positive integer entry id, or 0.
 */
export function useEntryId( contextPostId ) {
	return useSelect(
		( select ) => {
			const id =
				contextPostId || select( editorStore ).getCurrentPostId();
			return typeof id === 'number' && Number.isInteger( id ) && id > 0
				? id
				: 0;
		},
		[ contextPostId ]
	);
}
