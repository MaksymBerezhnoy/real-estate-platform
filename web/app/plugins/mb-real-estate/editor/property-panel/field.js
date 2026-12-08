import { TextControl, ToggleControl } from '@wordpress/components';
import { useState } from '@wordpress/element';

import { toAllowedNumber } from './number';

const NumberField = ( { schema, value, onChange, ...props } ) => {
	// Text being typed, so that an unfinished "-" or "50.0" is not overwritten on every key press.
	// It is shown only while it means the stored number: a corrected value appears at once.
	const [ draft, setDraft ] = useState( null );
	const isDraftShown = draft !== null && Number( draft ) === value;

	return (
		<TextControl
			{ ...props }
			type="number"
			min={ schema.minimum }
			max={ schema.maximum }
			step={ schema.type === 'integer' ? 1 : 'any' }
			value={ isDraftShown ? draft : ( value ?? '' ) }
			onChange={ ( text ) => {
				setDraft( text );
				onChange( toAllowedNumber( text, schema ) );
			} }
			onBlur={ () => setDraft( null ) }
		/>
	);
};

const Field = ( { schema, value, ...props } ) => {
	switch ( schema.type ) {
		case 'boolean':
			return <ToggleControl { ...props } checked={ !! value } />;
		case 'string':
			return (
				<TextControl
					{ ...props }
					maxLength={ schema.maxLength }
					value={ value ?? '' }
				/>
			);
		default:
			return (
				<NumberField { ...props } schema={ schema } value={ value } />
			);
	}
};

export default Field;
