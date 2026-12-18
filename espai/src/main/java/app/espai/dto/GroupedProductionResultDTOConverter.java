package app.espai.dto;

import app.espai.sdk.model.GroupedProductionResultDTO;
import app.espai.search.GroupedProductionResult;
import jakarta.enterprise.context.ApplicationScoped;
import jakarta.inject.Inject;

/**
 *
 * @author rborowski
 */
@ApplicationScoped
public class GroupedProductionResultDTOConverter {
  
  @Inject
  private ProductionDTOConverter productionConverter;
  
  @Inject
  private VenueDTOConverter venueConverter;
  
  public GroupedProductionResultDTO toDTO(GroupedProductionResult grouped) {
    GroupedProductionResultDTO result = new GroupedProductionResultDTO();
    result.setProduction(productionConverter.toDTO(grouped.getProduction()));
    result.setVenues(grouped.getVenues().stream()
            .map(v -> venueConverter.toDTO(v)).toList());
    result.setCities(grouped.getCities());
    
    return result;
  }
}
