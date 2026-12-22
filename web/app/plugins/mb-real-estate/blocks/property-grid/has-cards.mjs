/**
 * Checks whether the server put any cards into the grid. It marks their list with an attribute for this.
 *
 * @param {string} html Rendered block.
 * @return {boolean} Whether the grid has cards.
 */
export const hasCards = ( html ) => /<ul [^>]*\bdata-mbre-cards\b/.test( html );
