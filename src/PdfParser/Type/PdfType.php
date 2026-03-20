<?php

declare (strict_types=1);
/**
 * This file is part of FPDI
 *
 * @package   setasign\Fpdi
 * @copyright Copyright (c) 2026 Setasign GmbH & Co. KG (https://www.setasign.com)
 * @license   http://opensource.org/licenses/mit-license The MIT License
 */
namespace setasign\Fpdi\Pdf_Parser\Type;

use setasign\Fpdi\Pdf_Parser\Cross_Reference\Cross_Reference_Exception;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser;
use setasign\Fpdi\Pdf_Parser\Pdf_Parser_Exception;
/**
 * A class defining a PDF data type
 */
class Pdf_Type
{
    /**
     * Resolves a PdfType value to its value.
     *
     * This method is used to evaluate indirect and direct object references until a final value is reached.
     *
     * @param bool $stopAtIndirectObject
     * @param array $ensuredObjectsList A list of all ensured indirect objects to prevent recursion
     * @return PdfType
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public static function resolve(Pdf_Type $value, Pdf_Parser $parser, $stop_at_indirect_object = false, array &$ensured_objects_list = [])
    {
        if ($value instanceof Pdf_Indirect_Object_Reference) {
            $value = $parser->get_indirect_object($value->value);
        }
        if ($value instanceof Pdf_Indirect_Object) {
            if ($stop_at_indirect_object === true) {
                return $value;
            }
            if (\in_array($value->object_number, $ensured_objects_list, true)) {
                throw new Pdf_Parser_Exception(\sprintf('Indirect reference recursion detected (%s).', $value->object_number));
            }
            $ensured_objects_list[] = $value->object_number;
            return self::resolve($value->value, $parser, $stop_at_indirect_object, $ensured_objects_list);
        }
        return $value;
    }
    /**
     * Ensure that a value is an instance of a specific PDF type.
     *
     * @param string $type
     * @param PdfType $value
     * @param string $errorMessage
     * @throws PdfTypeException
     */
    protected static function ensure_type($type, $value, $error_message): object
    {
        if (!$value instanceof $type) {
            throw new Pdf_Type_Exception($error_message, Pdf_Type_Exception::INVALID_DATA_TYPE);
        }
        return $value;
    }
    /**
     * Flatten indirect object references to direct objects.
     *
     * @return PdfType
     * @throws CrossReferenceException
     * @throws PdfParserException
     */
    public static function flatten(Pdf_Type $value, Pdf_Parser $parser)
    {
        if ($value instanceof Pdf_Indirect_Object_Reference) {
            return self::flatten(self::resolve($value, $parser), $parser);
        }
        if ($value instanceof Pdf_Dictionary || $value instanceof Pdf_Array) {
            foreach ($value->value as $key => $_value) {
                $value->value[$key] = self::flatten($_value, $parser);
            }
        }
        if ($value instanceof Pdf_Stream) {
            throw new Pdf_Type_Exception('There is a stream object found which cannot be flattened to a direct object.');
        }
        return $value;
    }
    /**
     * The value of the PDF type.
     *
     * @var mixed
     */
    public $value;
}