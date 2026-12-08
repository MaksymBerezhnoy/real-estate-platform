import { TextControl, ToggleControl } from '@wordpress/components';
import { useState } from '@wordpress/element';

import { toAllowedNumber } from './number';

const NumberField = ( { schema, value, onChange, ...props } ) => {
	// Text being typed, null when the field shows the stored value. An unfinished "-" or "50."
	// is not a number yet, so the stored value alone would overwrite it on every key press.
	const [ draft, setDraft ] = useState( null );

	return (
		<TextControl
			{ ...props }
			type="number"
			min={ schema.minimum }
			max={ schema.maximum }
			step={ schema.type === 'integer' ? 1 : 'any' }
			value={ draft ?? value ?? '' }
			onChange={ ( text ) => {
				setDraft( text );
				onChange( toAllowedNumber( text, schema ) );
			} }
			onBlur={ () => setDraft( null ) }
		/>
	);
};

export default function Field( { schema, value, onChange, ...props } ) {
	switch ( schema.type ) {
		case 'boolean':
			return (
				<ToggleControl
					{ ...props }
					checked={ !! value }
					onChange={ onChange }
				/>
			);
		case 'string':
			return (
				<TextControl
					{ ...props }
					maxLength={ schema.maxLength }
					value={ value ?? '' }
					onChange={ onChange }
				/>
			);
		default:
			return (
				<NumberField
					{ ...props }
					schema={ schema }
					value={ value }
					onChange={ onChange }
				/>
			);
	}
}
