import { TextControl, ToggleControl } from '@wordpress/components';
import { useState } from '@wordpress/element';

// Same rules as MetaKey::sanitize(): empty becomes 0, the rest is limited to the range. One value
// outside the REST schema would make the whole post fail to save.
const toAllowedNumber = ( text, { type, minimum, maximum } ) => {
	const number = Math.min(
		maximum,
		Math.max( minimum, Number( text ) || 0 )
	);

	return type === 'integer' ? Math.round( number ) : number;
};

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
