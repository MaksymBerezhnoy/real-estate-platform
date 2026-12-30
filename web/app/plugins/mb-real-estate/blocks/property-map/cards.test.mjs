import assert from 'node:assert/strict';
// eslint-disable-next-line vitest/no-import-node-test -- Vitest is not installed, Node.js runs the tests.
import { test } from 'node:test';

import { parse } from 'parse5';

import { cleanCard, isAddressAllowed, isSrcsetAllowed } from './cards.mjs';

const BASE = 'https://example.test/map/';

// The nodes of a parsed page in the shape of the browser, as far as cleanCard() reads them.
const adapt = ( node ) => {
	if ( node.nodeName === '#text' ) {
		return { nodeType: 3, nodeValue: node.value };
	}

	if ( ! node.tagName ) {
		return { nodeType: 8 };
	}

	return {
		nodeType: 1,
		namespaceURI: node.namespaceURI,
		localName: node.tagName,
		attributes: node.attrs.map( ( { name, value, prefix } ) => ( {
			name: prefix ? `${ prefix }:${ name }` : name,
			value,
		} ) ),
		childNodes: node.childNodes.map( adapt ),
	};
};

// Parses HTML as a browser does, with the parser of the HTML standard.
const read = ( html ) =>
	parse( html )
		.childNodes.find( ( { tagName } ) => tagName === 'html' )
		.childNodes.find( ( { tagName } ) => tagName === 'body' )
		.childNodes.map( adapt );

// The same nodes as cleanCard() returns them when it drops nothing.
const keep = ( nodes ) =>
	nodes
		.filter( ( { nodeType } ) => nodeType !== 8 )
		.map( ( node ) =>
			node.nodeType === 3
				? node.nodeValue
				: {
						namespace: node.namespaceURI,
						tag: node.localName,
						attributes: node.attributes.map(
							( { name, value } ) => [ name, value ]
						),
						children: keep( node.childNodes ),
					}
		);

// What cleanCard() returns, written as HTML.
const write = ( items ) =>
	items
		.map( ( item ) => {
			if ( typeof item === 'string' ) {
				return item;
			}

			const attributes = item.attributes
				.map( ( [ name, value ] ) => ` ${ name }="${ value }"` )
				.join( '' );

			return `<${ item.tag }${ attributes }>${ write( item.children ) }</${
				item.tag
			}>`;
		} )
		.join( '' );

const clean = ( html ) => write( cleanCard( read( html ), BASE ) );

// A card with everything render.php of mbre/property-card can print.
const CARD = `<article class="mbre-property-card mbre-property-card--row wp-block-mbre-property-card">
	<h2 class="mbre-property-card__title">
		<a class="mbre-property-card__link" href="https://example.test/property/flat/"><span class="screen-reader-text">Flat &amp; garden</span></a>
	</h2>
	<div class="mbre-property-card__media">
		<img width="768" height="512" src="https://example.test/app/uploads/cover-768x512.jpg" class="mbre-property-card__image" alt="Photo: Flat &amp; garden" sizes="132px" decoding="async" loading="lazy" fetchpriority="low" srcset="https://example.test/app/uploads/cover-768x512.jpg 768w, https://example.test/app/uploads/cover-300x200.jpg 300w, /app/uploads/cover.jpg 2x">
		<svg class="mbre-property-card__icon mbre-property-card__placeholder" aria-hidden="true" width="48" height="48" viewBox="0 0 24 24"><rect x="3" y="7" width="18" height="13" rx="2"/><circle cx="12" cy="13.5" r="3.5"/><path d="M8 7l1.5-3h5L16 7"/></svg>
		<span class="mbre-property-card__badge mbre-property-card__badge--new">New</span>
		<span class="mbre-property-card__photos"><span aria-hidden="true">3</span><span class="screen-reader-text">3 photos</span></span>
	</div>
	<div class="mbre-property-card__body">
		<p class="mbre-property-card__row"><span class="mbre-property-card__price">$118 000</span><span class="mbre-property-card__note">$1 903 per m²</span></p>
		<ul class="mbre-property-card__facts" role="list"><li>2 rooms</li><li>62 m²</li></ul>
		<p class="mbre-property-card__address">Sadova &quot;1&quot;, Podil</p>
	</div>
</article>`;

test( 'cleanCard() leaves a card of the server as it is', () => {
	const nodes = read( CARD );

	assert.deepEqual( cleanCard( nodes, BASE ), keep( nodes ) );
	assert.match( clean( CARD ), /viewBox="0 0 24 24"/ );
} );

test( 'cleanCard() drops every element that a card does not have, with all it holds', () => {
	const hostile = {
		'<script>window.ran = 1</script>': '',
		'<p>a<script>window.ran = 1</script>b</p>': '<p>ab</p>',
		'<iframe src="https://example.test/" srcdoc="<script>parent.ran = 1</script>"></iframe>':
			'',
		'<template><img src=x onerror="ran = 1"></template>': '',
		'<p>a<!-- <script>ran = 1</script> -->b</p>': '<p>ab</p>',
		'<style>article { background: url(javascript:ran) }</style>': '',
		'<form action="javascript:ran = 1"><button>Go</button></form>': '',
		'<object data="javascript:ran = 1"></object><embed src="x"><base href="//evil.test/"><link rel="stylesheet" href="x"><meta http-equiv="refresh" content="0;javascript:ran = 1">':
			'',
		'<math><mi xlink:href="javascript:ran = 1">x</mi></math>': '',
		'<b><i>Loft</i></b>': '',
	};

	for ( const [ html, expected ] of Object.entries( hostile ) ) {
		assert.equal( clean( html ), expected, html );
	}
} );

test( 'cleanCard() keeps nothing of SVG that moves, refers or runs', () => {
	const hostile = {
		// The attack of the review: an animation writes the address after the page was checked.
		'<svg><a><animate attributeName="href" values="#;javascript:window.ran = 1"/><text>Trap</text></a></svg>':
			'<svg></svg>',
		'<svg><set attributeName="onmouseover" to="window.ran = 1"/><animateTransform/><animateMotion/></svg>':
			'<svg></svg>',
		'<svg><use href="data:image/svg+xml,<svg id=x onload=ran()>#x"/><image href="javascript:ran = 1"/></svg>':
			'<svg></svg>',
		'<svg><script>window.ran = 1</script><foreignObject><img src=x onerror="ran = 1"></foreignObject></svg>':
			'<svg></svg>',
		'<svg onload="window.ran = 1" viewBox="0 0 1 1"><path d="M0 0" onclick="ran = 1" style="fill:url(javascript:ran)"/></svg>':
			'<svg viewBox="0 0 1 1"><path d="M0 0"></path></svg>',
		// An element of HTML with the name of an allowed one of SVG, and the other way round.
		'<path d="M0 0"></path><svg><article>x</article></svg>': '<svg></svg>',
	};

	for ( const [ html, expected ] of Object.entries( hostile ) ) {
		assert.equal( clean( html ), expected, html );
	}
} );

test( 'cleanCard() drops every attribute that a card does not have', () => {
	const hostile = {
		'<img src="/a.jpg" onerror="window.ran = 1" onload="window.ran = 2">':
			'<img src="/a.jpg"></img>',
		'<a href="/property/a/" ONCLICK="window.ran = 1" target="_blank" download ping="https://evil.test/">A</a>':
			'<a href="/property/a/">A</a>',
		'<p style="background: url(javascript:ran)" id="main" data-wp-on--click="actions.retry" contenteditable>A</p>':
			'<p>A</p>',
		'<div class="a" role="list" aria-hidden="true" aria-label="B" tabindex="0" autofocus onfocus="ran = 1">C</div>':
			'<div class="a" role="list" aria-hidden="true" aria-label="B">C</div>',
		'<span href="/a/" src="/a.jpg">A</span>': '<span>A</span>',
	};

	for ( const [ html, expected ] of Object.entries( hostile ) ) {
		assert.equal( clean( html ), expected, html );
	}
} );

test( 'cleanCard() keeps only addresses of pages and files', () => {
	const refused = [
		'javascript:window.ran = 1',
		'JaVaScRiPt:window.ran = 1',
		'  javascript:window.ran = 1',
		'jav&#x09;ascript:window.ran = 1',
		'jav&#10;ascript:window.ran = 1',
		'&#106;avascript:window.ran = 1',
		'&#x1;javascript:window.ran = 1',
		'data:text/html,<script>parent.ran = 1</script>',
		'DATA:text/html;base64,PHNjcmlwdD4=',
		'vbscript:ran',
		'blob:https://example.test/1',
		'file:///etc/passwd',
		'mailto:a@example.test',
		'https://',
	];

	for ( const address of refused ) {
		assert.equal(
			clean( `<a href="${ address }">A</a><img src="${ address }">` ),
			'<a>A</a><img></img>',
			address
		);
		assert.equal(
			clean( `<img srcset="/a.jpg 1x, ${ address } 2x">` ),
			'<img></img>',
			address
		);
	}

	for ( const address of [
		'https://example.test/property/a/',
		'http://example.test/a.jpg',
		'//example.test/a.jpg',
		'/property/a/',
		'a.jpg',
		'#top',
		'?page=2',
	] ) {
		assert.equal( isAddressAllowed( address, BASE ), true, address );
	}
} );

test( 'isSrcsetAllowed() takes addresses with a width or a density and nothing else', () => {
	for ( const srcset of [
		'/a.jpg',
		'/a.jpg 300w',
		'/a.jpg 300w, https://example.test/b.jpg 768w',
		' /a.jpg 1x ,\n\t/b.jpg 1.5x ',
	] ) {
		assert.equal( isSrcsetAllowed( srcset, BASE ), true, srcset );
	}

	for ( const srcset of [
		'',
		'/a.jpg 300w,',
		'/a.jpg 300w 2x',
		'/a.jpg wide',
		'/a.jpg 300w, javascript:ran 2x',
		'data:image/svg+xml,<svg onload=ran()> 1x',
	] ) {
		assert.equal( isSrcsetAllowed( srcset, BASE ), false, srcset );
	}
} );
