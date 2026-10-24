<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\Ocra;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Fluid 5.3 component collection of the Ocra theme (Architecture.md §4): Atom, Molecule,
 * Organism and Layout components below Resources/Private/Themes/Ocra/Components/, used as
 * <ocra:atom.slice/> with
 * xmlns:ocra="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/Ocra/ComponentCollection".
 */
final class ComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:webcon_templates/Resources/Private/Themes/Ocra/Components/'),
        ]);

        return $templatePaths;
    }
}
