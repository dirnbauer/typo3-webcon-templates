<?php

declare(strict_types=1);

namespace Webconsulting\WebconTemplates\Components\Fernlow;

use TYPO3\CMS\Core\Utility\GeneralUtility;
use TYPO3Fluid\Fluid\Core\Component\AbstractComponentCollection;
use TYPO3Fluid\Fluid\View\TemplatePaths;

/**
 * Fluid 5.3 component collection of the Fernlow theme (contract §4).
 *
 * Templates declare it per file:
 *   xmlns:fernlow="http://typo3.org/ns/Webconsulting/WebconTemplates/Components/Fernlow/ComponentCollection"
 * and call <fernlow:atom.button …>, <fernlow:molecule.statement …>, <fernlow:organism.siteHeader …>.
 * Components live in Resources/Private/Themes/Fernlow/Components/{Atom,Molecule,Organism,Layout}/<Name>/<Name>.fluid.html.
 */
final class ComponentCollection extends AbstractComponentCollection
{
    public function getTemplatePaths(): TemplatePaths
    {
        $templatePaths = new TemplatePaths();
        $templatePaths->setTemplateRootPaths([
            GeneralUtility::getFileAbsFileName('EXT:webcon_templates/Resources/Private/Themes/Fernlow/Components/'),
        ]);

        return $templatePaths;
    }
}
